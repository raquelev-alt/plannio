<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * INB-02 e INB-03 · Bandeja unificada: comentarios, mensajes y reseñas de las marcas a las que accede la persona.
 * Es una herramienta del equipo: exige «content.create», que los usuarios de clientes no tienen.
 * El envío a las redes necesita permisos que cada plataforma aún debe aprobar. Con los conectores de prueba, la respuesta
 * se guarda y se rotula DEMO; sin ellos se rechaza, para no dar por enviado algo que el contacto nunca recibió.
 */
final class InboxController extends Controller
{
    private const PERMISSION = 'content.create';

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

        return response()->json(['data' => $rows, 'counts' => $counts, 'people' => $people, 'demo' => $this->demo()]);
    }

    public function show(string $thread): JsonResponse
    {
        return response()->json($this->full($this->thread($thread)->id));
    }

    public function reply(Request $request, string $thread): JsonResponse
    {
        $row = $this->thread($thread, 'work');
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Escribe una respuesta.'])['body'];
        abort_unless($this->demo(), 409, 'Responder desde Plannio estará disponible cuando la red apruebe el permiso de mensajes.');
        DB::insert("INSERT INTO inbox_messages (tenant_id, thread_id, direction, body, sent_by) VALUES (?,?,'out',?,?)", [$this->access()->tenantId, $row->id, $body, $this->access()->membershipId]);
        DB::update("UPDATE inbox_threads SET status = 'pending', last_message_at = now(), updated_at = now() WHERE id = ?", [$row->id]);
        Audit::log('inbox.replied', 'inbox_thread', $row->id, null, ['demo' => true]);

        return response()->json($this->full($row->id), 201);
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
        $row = DB::selectOne('SELECT id, brand_id, status, assigned_to, contact_name FROM inbox_threads WHERE id = ?', [self::uuidOr404($id)]);
        abort_if($row === null, 404, 'No encontramos esta conversación.');
        $this->needBrand(self::PERMISSION, $row->brand_id, $level);

        return $row;
    }

    private function full(string $id): object
    {
        $row = DB::selectOne($this->select()."it.created_at {$this->from()} WHERE it.id = ?", [$id]);
        $row->messages = DB::select('SELECT m.id, m.direction, m.body, m.created_at, p.name AS author FROM inbox_messages m LEFT JOIN tenant_people() p ON p.membership_id = m.sent_by
            WHERE m.thread_id = ? ORDER BY m.created_at, m.direction', [$id]);
        $row->can_reply = $this->access()->canBrand(self::PERMISSION, $row->brand_id, 'work');
        $row->demo = $this->demo();
        // Sin el permiso de mensajes de la red no se puede responder desde aquí: la pantalla lo explica en vez de ofrecer un botón que falla.
        $row->reply_available = $this->demo();

        return $row;
    }

    private function select(): string
    {
        return 'SELECT it.id, it.brand_id, b.name AS brand_name, b.color AS brand_color, sa.platform_code, sa.display_name AS account_name, it.kind, it.contact_name, it.status,
              it.assigned_to, ap.name AS assigned_name, it.last_message_at, (SELECT gr.rating FROM gbp_reviews gr WHERE gr.social_account_id = it.social_account_id AND gr.external_review_id = it.external_thread_id) AS rating, ';
    }

    private function from(): string
    {
        return 'FROM inbox_threads it JOIN brands b ON b.id = it.brand_id JOIN social_accounts sa ON sa.id = it.social_account_id LEFT JOIN tenant_people() ap ON ap.membership_id = it.assigned_to';
    }

    private function demo(): bool
    {
        return (bool) config('plannio.force_fake_connectors');
    }
}
