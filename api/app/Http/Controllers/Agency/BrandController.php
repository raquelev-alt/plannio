<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** MAR-01..04 · Marcas, empresas cliente y grupos de hashtags. */
final class BrandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->need('brands.view');
        [$where, $args] = $this->access()->brandFilter('b.id');
        $status = $request->query('status') === 'archived' ? "b.status = 'archived'" : "b.status <> 'archived'";
        $rows = DB::select("SELECT b.id, b.name, b.slug, b.sector, b.color, b.timezone, b.status, b.lock_version, b.client_id, c.name AS client_name,
              (SELECT coalesce(json_agg(json_build_object('platform', sa.platform_code, 'status', sa.status) ORDER BY sa.platform_code), '[]'::json)
                 FROM social_accounts sa WHERE sa.brand_id = b.id AND sa.deleted_at IS NULL) AS accounts,
              (SELECT count(*) FROM content_items ci WHERE ci.brand_id = b.id AND ci.deleted_at IS NULL AND ci.status = 'pending_approval') AS pending_approval,
              (SELECT count(*) FROM content_items ci WHERE ci.brand_id = b.id AND ci.deleted_at IS NULL AND ci.status = 'scheduled') AS scheduled
            FROM brands b LEFT JOIN clients c ON c.id = b.client_id
            WHERE b.deleted_at IS NULL AND $status AND $where ORDER BY b.name", $args);
        foreach ($rows as $r) {
            $r->accounts = json_decode($r->accounts);
        }

        return response()->json(['data' => $rows]);
    }

    public function show(string $brand): JsonResponse
    {
        $this->needBrand('brands.view', $brand);
        $b = DB::selectOne('SELECT b.*, c.name AS client_name FROM brands b LEFT JOIN clients c ON c.id = b.client_id WHERE b.id = ?', [$brand]);
        $b->hashtag_sets = DB::select('SELECT id, name, tags FROM hashtag_sets WHERE brand_id = ? ORDER BY name', [$brand]);
        foreach ($b->hashtag_sets as $h) {
            $h->tags = self::arr($h->tags);
        }
        $b->members = DB::select('SELECT p.membership_id, p.name, p.email, p.role_name, p.audience, bm.access, bm.receives_reports
            FROM brand_members bm JOIN tenant_people() p ON p.membership_id = bm.membership_id WHERE bm.brand_id = ? ORDER BY p.name', [$brand]);

        return response()->json($b);
    }

    public function store(Request $request): JsonResponse
    {
        $this->need('brands.manage');
        $data = $this->validated($request);
        PlanLimits::assertCanAddBrand();
        $slug = $this->uniqueSlug($data['name']);
        $row = DB::selectOne('INSERT INTO brands (tenant_id, client_id, name, slug, sector, color, timezone) VALUES (?,?,?,?,?,?,?) RETURNING *',
            [$this->access()->tenantId, $data['client_id'] ?? null, $data['name'], $slug, $data['sector'] ?? null, $data['color'] ?? null, $data['timezone'] ?? 'America/Lima']);
        Audit::log('brand.created', 'brand', $row->id, null, ['name' => $row->name]);

        return response()->json($row, 201);
    }

    public function update(Request $request, string $brand): JsonResponse
    {
        $this->needBrand('brands.manage', $brand, 'manage');
        $data = $this->validated($request) + $request->validate(['lock_version' => ['required', 'integer']]);
        $before = DB::selectOne('SELECT name, sector, color, timezone, client_id FROM brands WHERE id = ?', [$brand]);
        // Concurrencia optimista: si otra persona guardó antes, no se pisa su cambio.
        $n = DB::update('UPDATE brands SET name = ?, sector = ?, color = ?, timezone = ?, client_id = ? WHERE id = ? AND lock_version = ?',
            [$data['name'], $data['sector'] ?? null, $data['color'] ?? null, $data['timezone'] ?? 'America/Lima', $data['client_id'] ?? null, $brand, $data['lock_version']]);
        abort_if($n === 0, 409, 'Otra persona cambió esta marca; recarga para ver sus cambios');
        Audit::log('brand.updated', 'brand', $brand, $before, $data);

        return response()->json(DB::selectOne('SELECT * FROM brands WHERE id = ?', [$brand]));
    }

    public function archive(string $brand): JsonResponse
    {
        $this->needBrand('brands.manage', $brand, 'manage');
        DB::update("UPDATE brands SET status = 'archived' WHERE id = ?", [$brand]);
        Audit::log('brand.archived', 'brand', $brand);

        return response()->json(['ok' => true, 'undo' => "/brands/$brand/restore"]);
    }

    public function restore(string $brand): JsonResponse
    {
        $this->needBrand('brands.manage', $brand, 'manage');
        if (DB::selectOne('SELECT status FROM brands WHERE id = ?', [$brand])->status === 'archived') {
            PlanLimits::assertCanAddBrand();
        }
        DB::update("UPDATE brands SET status = 'active' WHERE id = ?", [$brand]);
        Audit::log('brand.restored', 'brand', $brand);

        return response()->json(['ok' => true]);
    }

    public function saveHashtagSet(Request $request, string $brand): JsonResponse
    {
        $this->needBrand('content.create', $brand, 'work');
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'tags' => ['required', 'array', 'min:1', 'max:60'], 'tags.*' => ['string', 'regex:/^#[\p{L}\p{N}_]{1,80}$/u']]);
        $row = DB::selectOne('INSERT INTO hashtag_sets (tenant_id, brand_id, name, tags) VALUES (?,?,?,?::text[]) RETURNING id, name',
            [$this->access()->tenantId, $brand, $data['name'], '{'.implode(',', $data['tags']).'}']);

        return response()->json($row, 201);
    }

    // ---- MAR-03 Empresas cliente ---------------------------------------------------------
    public function clients(): JsonResponse
    {
        $this->need('brands.manage');

        return response()->json(['data' => DB::select('SELECT c.id, c.name, c.legal_name, c.tax_id, c.contact_name, c.contact_email, c.contact_phone, c.notes,
            (SELECT count(*) FROM brands b WHERE b.client_id = c.id AND b.deleted_at IS NULL) AS brands
            FROM clients c WHERE c.deleted_at IS NULL ORDER BY c.name')]);
    }

    public function storeClient(Request $request): JsonResponse
    {
        $this->need('brands.manage');
        $d = $this->clientData($request);
        $row = DB::selectOne('INSERT INTO clients (tenant_id, name, legal_name, tax_id, contact_name, contact_email, contact_phone, notes) VALUES (?,?,?,?,?,?,?,?) RETURNING *',
            [$this->access()->tenantId, $d['name'], $d['legal_name'] ?? null, $d['tax_id'] ?? null, $d['contact_name'] ?? null, $d['contact_email'] ?? null, $d['contact_phone'] ?? null, $d['notes'] ?? null]);
        Audit::log('client.created', 'client', $row->id, null, ['name' => $row->name]);

        return response()->json($row, 201);
    }

    public function updateClient(Request $request, string $client): JsonResponse
    {
        $this->need('brands.manage');
        $d = $this->clientData($request);
        $n = DB::update('UPDATE clients SET name=?, legal_name=?, tax_id=?, contact_name=?, contact_email=?, contact_phone=?, notes=? WHERE id = ? AND deleted_at IS NULL',
            [$d['name'], $d['legal_name'] ?? null, $d['tax_id'] ?? null, $d['contact_name'] ?? null, $d['contact_email'] ?? null, $d['contact_phone'] ?? null, $d['notes'] ?? null, self::uuidOr404($client)]);
        abort_if($n === 0, 404, 'No encontramos este cliente.');
        Audit::log('client.updated', 'client', $client);

        return response()->json(['ok' => true]);
    }

    public function destroyClient(string $client): JsonResponse
    {
        $this->need('brands.manage');
        $client = self::uuidOr404($client);
        abort_if(DB::selectOne('SELECT 1 AS x FROM brands WHERE client_id = ? AND deleted_at IS NULL', [$client]) !== null, 422, 'Este cliente tiene marcas. Reasígnalas antes de eliminarlo.');
        $n = DB::update('UPDATE clients SET deleted_at = now() WHERE id = ? AND deleted_at IS NULL', [$client]);
        abort_if($n === 0, 404, 'No encontramos este cliente.');
        Audit::log('client.deleted', 'client', $client);

        return response()->json(['ok' => true]);
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'], 'sector' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'timezone' => ['nullable', 'timezone:all'], 'client_id' => ['nullable', 'uuid'],
        ], ['name.required' => 'Escribe el nombre de la marca.', 'color.regex' => 'El color debe tener el formato #RRGGBB.']);
        if (! empty($d['client_id'])) {
            abort_if(DB::selectOne('SELECT 1 AS x FROM clients WHERE id = ? AND deleted_at IS NULL', [$d['client_id']]) === null, 422, 'El cliente indicado no existe.');
        }

        return $d;
    }

    /** @return array<string,mixed> */
    private function clientData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'legal_name' => ['nullable', 'string', 'max:160'],
            'tax_id' => ['nullable', 'regex:/^[0-9]{11}$/'], 'contact_name' => ['nullable', 'string', 'max:80'],
            'contact_email' => ['nullable', 'email:rfc'], 'contact_phone' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:2000'],
        ], ['tax_id.regex' => 'El RUC debe tener 11 dígitos.']);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'marca';
        $base = strlen($base) < 2 ? $base.'-1' : $base;
        $slug = $base;
        for ($i = 2; DB::selectOne('SELECT 1 AS x FROM brands WHERE slug = ? AND deleted_at IS NULL', [$slug]) !== null; $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** @return list<string> */
    public static function arr(?string $pg): array
    {
        $pg = trim((string) $pg, '{}');

        return $pg === '' ? [] : array_map(fn ($s) => trim($s, '"'), explode(',', $pg));
    }
}
