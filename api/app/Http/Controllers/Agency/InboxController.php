<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Contracts\InboxConnector;
use App\Integrations\IntegrationSettings;
use App\Support\Audit;
use App\Support\DataOrigin;
use App\Support\Notify;
use App\Support\TenantContext;
use App\Support\TokenVault;
use App\Sync\Jobs\SyncInboxJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * INB-02 e INB-03 · Bandeja unificada: comentarios, mensajes y reseñas de las marcas a las que accede la persona.
 * Es una herramienta del equipo: exige «content.create», que los usuarios de clientes no tienen.
 * La respuesta se publica primero en la red y solo se guarda cuando la red la acepta. Si la cuenta es de ejemplo o falta
 * el permiso, se rechaza y se explica por qué. En las pruebas automáticas (conectores de prueba) se guarda rotulada DEMO.
 */
final class InboxController extends Controller
{
    private const PERMISSION = 'content.create';

    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly IntegrationSettings $integrations) {}

    public function index(Request $request): JsonResponse
    {
        $this->need(self::PERMISSION);
        $q = $request->validate(['status' => ['nullable', 'in:open,pending,closed'], 'kind' => ['nullable', 'in:comment,direct_message,review'], 'brand_id' => ['nullable', 'uuid'],
            'platform' => ['nullable', 'string', 'max:40'], 'q' => ['nullable', 'string', 'max:80']]);
        [$where, $args] = $this->access()->brandFilter('it.brand_id');
        foreach (['kind' => 'it.kind = ?', 'brand_id' => 'it.brand_id = ?', 'platform' => 'sa.platform_code = ?'] as $key => $condition) {
            if (! empty($q[$key])) {
                $where .= " AND $condition";
                $args[] = $q[$key];
            }
        }
        if (! empty($q['q'])) {
            $like = '%'.addcslashes($q['q'], '%_\\').'%';
            $where .= ' AND (it.contact_name ILIKE ? OR EXISTS (SELECT 1 FROM inbox_messages x WHERE x.thread_id = it.id AND x.body ILIKE ?))';
            array_push($args, $like, $like);
        }
        // Las cifras por estado respetan los demás filtros, así no cambian al elegir un estado.
        $counts = ['open' => 0, 'pending' => 0, 'closed' => 0];
        foreach (DB::select("SELECT it.status, count(*) AS n FROM inbox_threads it JOIN social_accounts sa ON sa.id = it.social_account_id WHERE $where GROUP BY it.status", $args) as $r) {
            $counts[$r->status] = (int) $r->n;
        }
        if (! empty($q['status'])) {
            $where .= ' AND it.status = ?';
            $args[] = $q['status'];
        }
        $rows = DB::select($this->select()."(SELECT m.body FROM inbox_messages m WHERE m.thread_id = it.id ORDER BY m.created_at DESC LIMIT 1) AS last_body,
              (SELECT m.direction FROM inbox_messages m WHERE m.thread_id = it.id ORDER BY m.created_at DESC LIMIT 1) AS last_direction
            {$this->from()} WHERE $where ORDER BY it.last_message_at DESC NULLS LAST LIMIT 100", $args);
        $people = DB::select("SELECT p.membership_id AS id, p.name FROM tenant_people() p JOIN memberships m ON m.id = p.membership_id JOIN roles r ON r.id = m.role_id
            WHERE m.status = 'active' AND r.audience = 'agency' ORDER BY p.name");

        return response()->json(['data' => $rows, 'counts' => $counts, 'people' => $people, 'demo' => $this->demo(), 'demo_data' => DataOrigin::hasSamples($this->access()->brandFilter('sa.brand_id')[0], $this->access()->brandFilter('sa.brand_id')[1])]);
    }

    public function show(string $thread): JsonResponse
    {
        return response()->json($this->full($this->thread($thread)->id));
    }

    public function reply(Request $request, string $thread): JsonResponse
    {
        $row = $this->thread($thread, 'work');
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Escribe una respuesta.'])['body'];
        $external = null;
        if (! $this->demo()) {
            $why = $this->blocker($row->social_account_id);
            abort_if($why !== null, 409, (string) $why);
            $a = DB::selectOne('SELECT id, tenant_id, platform_code, external_account_id FROM social_accounts WHERE id = ?', [$row->social_account_id]);
            $c = $this->registry->for($a->platform_code, $this->integrations->for($a->platform_code));
            abort_unless($c instanceof InboxConnector, 409, 'Esta red no permite responder desde Plannio.');
            try {
                $external = $c->reply($this->vault->freshTokens($a->id, $a->tenant_id, $c), $a->external_account_id, $row->external_thread_id, $body);
            } catch (\RuntimeException $e) {
                abort(502, $e->getMessage());
            }
        }
        DB::insert("INSERT INTO inbox_messages (tenant_id, thread_id, direction, body, sent_by, external_id) VALUES (?,?,'out',?,?,?) ON CONFLICT (tenant_id, thread_id, external_id) WHERE external_id IS NOT NULL DO UPDATE SET body = EXCLUDED.body, sent_by = EXCLUDED.sent_by, created_at = now()",
            [$this->access()->tenantId, $row->id, $body, $this->access()->membershipId, $external]);
        DB::update("UPDATE inbox_threads SET status = 'pending', last_message_at = now(), updated_at = now() WHERE id = ?", [$row->id]);
        Audit::log('inbox.replied', 'inbox_thread', $row->id, null, ['demo' => $this->demo(), 'external_id' => $external]);

        return response()->json($this->full($row->id), 201);
    }

    /** Pide ahora los comentarios y reseñas de las cuentas reales que ve la persona. */
    public function sync(Request $request): JsonResponse
    {
        $this->need(self::PERMISSION);
        [$where, $args] = $this->access()->brandFilter('sa.brand_id');
        $ids = array_column(DB::select("SELECT sa.id FROM social_accounts sa WHERE sa.deleted_at IS NULL AND sa.status IN ('connected','expiring') AND sa.platform_code IN ('facebook','instagram','youtube','google_business') AND NOT (".DataOrigin::SAMPLE.") AND $where", $args), 'id');
        abort_if($ids === [], 422, 'Aún no hay cuentas reales conectadas. Conecta Facebook, Instagram, YouTube o Google Business en Conexiones.');
        $tenant = $this->access()->tenantId;
        TenantContext::afterCommitting(fn () => array_map(fn ($id) => SyncInboxJob::dispatch($tenant, $id)->onQueue('sync'), $ids));

        return response()->json(['ok' => true, 'accounts' => count($ids)]);
    }

    public function update(Request $request, string $thread): JsonResponse
    {
        $row = $this->thread($thread, 'work');
        $d = $request->validate(['status' => ['sometimes', 'in:open,pending,closed'], 'assigned_to' => ['sometimes', 'nullable', 'uuid']]);
        if (array_key_exists('assigned_to', $d) && $d['assigned_to'] !== $row->assigned_to) {
            if ($d['assigned_to'] !== null) {
                $ok = DB::selectOne("SELECT 1 AS x FROM memberships m JOIN roles r ON r.id = m.role_id WHERE m.id = ? AND m.status = 'active' AND r.audience = 'agency'
                    AND (EXISTS (SELECT 1 FROM brand_members bm WHERE bm.membership_id = m.id AND bm.brand_id = ?)
                      OR EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_code = 'brands.manage'))", [$d['assigned_to'], $row->brand_id]);
                abort_if($ok === null, 422, 'Esa persona no trabaja con esta marca.');
            }
            DB::update('UPDATE inbox_threads SET assigned_to = ?, updated_at = now() WHERE id = ?', [$d['assigned_to'], $row->id]);
            if ($d['assigned_to'] !== null && $d['assigned_to'] !== $this->access()->membershipId) {
                Notify::membership($d['assigned_to'], 'inbox_assigned', 'Te asignaron una conversación', $row->contact_name, '/app/bandeja?abrir='.$row->id);
            }
        }
        if (isset($d['status'])) {
            DB::update('UPDATE inbox_threads SET status = ?, updated_at = now() WHERE id = ?', [$d['status'], $row->id]);
        }
        Audit::log('inbox.updated', 'inbox_thread', $row->id, ['status' => $row->status, 'assigned_to' => $row->assigned_to], $d);

        return response()->json($this->full($row->id));
    }

    private function thread(string $id, string $level = 'view'): object
    {
        $this->need(self::PERMISSION);
        $row = DB::selectOne('SELECT id, brand_id, social_account_id, external_thread_id, status, assigned_to, contact_name FROM inbox_threads WHERE id = ?', [self::uuidOr404($id)]);
        abort_if($row === null, 404, 'No encontramos esta conversación.');
        $this->needBrand(self::PERMISSION, $row->brand_id, $level);

        return $row;
    }

    private function full(string $id): object
    {
        $row = DB::selectOne($this->select()."it.created_at {$this->from()} WHERE it.id = ?", [$id]);
        $row->messages = DB::select('SELECT m.id, m.direction, m.body, m.created_at, coalesce(p.name, m.author_name) AS author FROM inbox_messages m LEFT JOIN tenant_people() p ON p.membership_id = m.sent_by
            WHERE m.thread_id = ? ORDER BY m.created_at, m.direction', [$id]);
        $row->can_reply = $this->access()->canBrand(self::PERMISSION, $row->brand_id, 'work');
        $row->demo = $this->demo();
        // Si no se puede responder, la pantalla explica por qué en vez de ofrecer un botón que falla.
        $row->reply_blocker = $this->demo() ? null : $this->blocker($row->social_account_id);

        return $row;
    }

    private function blocker(string $account): ?string
    {
        $a = DB::selectOne('SELECT sa.platform_code, sa.status, ac.scopes, '.DataOrigin::SAMPLE.' AS is_sample FROM social_accounts sa LEFT JOIN account_credentials ac ON ac.social_account_id = sa.id WHERE sa.id = ? AND sa.deleted_at IS NULL', [$account]);
        if ($a === null) {
            return 'La cuenta ya no está conectada a Plannio.';
        }
        if ($a->is_sample) {
            return 'Es una conversación de ejemplo: no existe en la red y no se puede responder. Conecta la cuenta real en Conexiones.';
        }
        if (in_array($a->status, ['expired', 'revoked'], true)) {
            return 'El acceso a esta cuenta venció. Vuelve a conectarla en Conexiones para responder.';
        }
        $c = $this->registry->for($a->platform_code, $this->integrations->for($a->platform_code));
        $need = $c instanceof InboxConnector ? $c->inboxScopes() : null;

        return match (true) {
            $need === null => 'Esta red no permite responder desde Plannio.',
            array_diff($need, TokenVault::scopes($a->scopes)) !== [] => 'Falta el permiso para responder comentarios. Vuelve a conectar la cuenta y acéptalo.',
            default => null,
        };
    }

    private function select(): string
    {
        return 'SELECT it.id, it.brand_id, b.name AS brand_name, b.color AS brand_color, sa.platform_code, sa.display_name AS account_name, it.kind, it.contact_name, it.status, it.permalink, it.social_account_id, it.network_reply_body, it.network_reply_at,
              it.assigned_to, ap.name AS assigned_name, it.last_message_at, (SELECT gr.rating FROM gbp_reviews gr WHERE gr.social_account_id = it.social_account_id AND gr.external_review_id = it.external_thread_id) AS rating, ';
    }

    private function from(): string
    {
        return 'FROM inbox_threads it JOIN brands b ON b.id = it.brand_id JOIN social_accounts sa ON sa.id = it.social_account_id LEFT JOIN tenant_people() ap ON ap.membership_id = it.assigned_to';
    }

    private function demo(): bool
    {
        return config('plannio.force_fake_connectors') && $this->registry->forcesFake();
    }
}
