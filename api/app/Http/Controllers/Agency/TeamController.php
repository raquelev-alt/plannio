<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Messaging\MailProvider;
use App\Support\Audit;
use App\Support\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** USR-01..03 · Equipo, usuarios de clientes, invitaciones y matriz de roles. */
final class TeamController extends Controller
{
    public function index(): JsonResponse
    {
        $this->need('users.manage');
        $people = DB::select('SELECT p.*, (SELECT coalesce(json_agg(json_build_object(\'brand_id\', bm.brand_id, \'access\', bm.access, \'receives_reports\', bm.receives_reports)), \'[]\'::json)
            FROM brand_members bm WHERE bm.membership_id = p.membership_id) AS brands FROM tenant_people() p ORDER BY p.audience, p.name');
        foreach ($people as $p) {
            $p->brands = json_decode($p->brands);
        }
        $inv = DB::select('SELECT i.id, i.email, r.code AS role_code, r.name AS role_name, i.brand_ids, i.expires_at, i.created_at
            FROM invitations i JOIN roles r ON r.id = i.role_id WHERE i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > now() ORDER BY i.created_at DESC');
        foreach ($inv as $i) {
            $i->brand_ids = BrandController::arr($i->brand_ids);
        }

        return response()->json(['people' => $people, 'invitations' => $inv, 'subscription' => PlanLimits::subscription()]);
    }

    public function roles(): JsonResponse
    {
        $this->need('users.manage');
        $roles = DB::select("SELECT r.id, r.code, r.name, r.audience, r.is_system,
            (SELECT coalesce(json_agg(rp.permission_code ORDER BY rp.permission_code), '[]'::json) FROM role_permissions rp WHERE rp.role_id = r.id) AS permissions
            FROM roles r ORDER BY r.audience, r.is_system DESC, r.name");
        foreach ($roles as $r) {
            $r->permissions = json_decode($r->permissions);
        }

        return response()->json(['roles' => $roles, 'permissions' => DB::select('SELECT code, module, description FROM permissions ORDER BY module, code')]);
    }

    public function invite(Request $request, MailProvider $mail): JsonResponse
    {
        $this->need('users.manage');
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'], 'role_id' => ['required', 'uuid'],
            'brand_ids' => ['array'], 'brand_ids.*' => ['uuid'],
        ], ['email.email' => 'Escribe un correo válido']);
        $role = DB::selectOne('SELECT id, code, name, audience FROM roles WHERE id = ?', [$data['role_id']]);
        abort_if($role === null, 422, 'El rol indicado no existe.');
        // Solo el dueño puede crear otro dueño.
        abort_if($role->code === 'owner' && $this->access()->roleCode !== 'owner', 403, 'Solo el dueño de la agencia puede invitar a otro dueño.');
        $brands = array_values(array_unique($data['brand_ids'] ?? []));
        if ($brands !== []) {
            $found = (int) DB::selectOne('SELECT count(*) AS n FROM brands WHERE deleted_at IS NULL AND id IN ('.implode(',', array_fill(0, count($brands), '?')).')', $brands)->n;
            abort_if($found !== count($brands), 422, 'Alguna de las marcas indicadas no existe.');
        }
        abort_if($role->audience === 'client' && $brands === [], 422, 'Elige al menos una marca para el usuario del cliente.');
        abort_if(DB::selectOne('SELECT 1 AS x FROM tenant_people() WHERE lower(email) = lower(?) AND status <> \'disabled\'', [$data['email']]) !== null, 422, 'Esta persona ya forma parte de la agencia.');
        PlanLimits::assertCanAddUser($role->audience);

        $token = Str::random(48);
        DB::update('UPDATE invitations SET revoked_at = now() WHERE lower(email) = lower(?) AND accepted_at IS NULL AND revoked_at IS NULL', [$data['email']]);
        $row = DB::selectOne('INSERT INTO invitations (tenant_id, email, role_id, brand_ids, token_hash, invited_by, expires_at)
            VALUES (?, lower(?), ?, ?::uuid[], ?, ?, now() + interval \'7 days\') RETURNING id, expires_at',
            [$this->access()->tenantId, $data['email'], $role->id, '{'.implode(',', $brands).'}', hash('sha256', $token), $this->access()->membershipId]);
        $url = rtrim((string) config('plannio.urls.app'), '/').'/invitacion/'.$token;
        $agency = app('tenant')->name;
        $mail->send($data['email'], "Te invitaron a $agency en Plannio", "Hola,\n\n$agency te invitó a Plannio como {$role->name}.\nAcepta la invitación (vence en 7 días):\n$url", $this->access()->tenantId);
        Audit::log('user.invited', 'invitation', $row->id, null, ['email' => $data['email'], 'role' => $role->code]);

        // El enlace solo se devuelve fuera de producción, para probar sin correo.
        return response()->json(['id' => $row->id, 'expires_at' => $row->expires_at] + (app()->environment('production') ? [] : ['accept_url' => $url]), 201);
    }

    public function revokeInvitation(string $invitation): JsonResponse
    {
        $this->need('users.manage');
        $n = DB::update('UPDATE invitations SET revoked_at = now() WHERE id = ? AND accepted_at IS NULL AND revoked_at IS NULL', [self::uuidOr404($invitation)]);
        abort_if($n === 0, 404, 'No encontramos esta invitación.');
        Audit::log('user.invitation_revoked', 'invitation', $invitation);

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, string $membership): JsonResponse
    {
        $this->need('users.manage');
        $membership = self::uuidOr404($membership);
        $data = $request->validate([
            'role_id' => ['sometimes', 'uuid'], 'status' => ['sometimes', 'in:active,disabled'],
            'brands' => ['sometimes', 'array'], 'brands.*.brand_id' => ['required', 'uuid'], 'brands.*.access' => ['required', 'in:manage,publish,view,approve'],
            'brands.*.receives_reports' => ['sometimes', 'boolean'],
        ]);
        $target = DB::selectOne('SELECT * FROM tenant_people() WHERE membership_id = ?', [$membership]);
        abort_if($target === null, 404, 'No encontramos a esta persona.');
        $me = $this->access();
        abort_if($target->role_code === 'owner' && $me->roleCode !== 'owner', 403, 'Solo el dueño puede cambiar a otro dueño.');

        $newRole = isset($data['role_id']) ? DB::selectOne('SELECT id, code, audience FROM roles WHERE id = ?', [$data['role_id']]) : null;
        abort_if(isset($data['role_id']) && $newRole === null, 422, 'El rol indicado no existe.');
        abort_if($newRole !== null && $newRole->code === 'owner' && $me->roleCode !== 'owner', 403, 'Solo el dueño puede asignar el rol de dueño.');
        $losesOwner = $target->role_code === 'owner' && (($newRole !== null && $newRole->code !== 'owner') || ($data['status'] ?? 'active') === 'disabled');
        if ($losesOwner) {
            $owners = (int) DB::selectOne("SELECT count(*) AS n FROM tenant_people() WHERE role_code = 'owner' AND status = 'active'")->n;
            abort_if($owners <= 1, 422, 'La agencia debe conservar al menos un dueño activo.');
        }
        abort_if($membership === $me->membershipId && ($data['status'] ?? null) === 'disabled', 422, 'No puedes desactivar tu propia cuenta.');

        if ($newRole !== null) {
            DB::update('UPDATE memberships SET role_id = ? WHERE id = ?', [$newRole->id, $membership]);
        }
        if (isset($data['status'])) {
            DB::update('UPDATE memberships SET status = ? WHERE id = ?', [$data['status'], $membership]);
        }
        if (array_key_exists('brands', $data)) {
            DB::delete('DELETE FROM brand_members WHERE membership_id = ?', [$membership]);
            foreach ($data['brands'] as $b) {
                abort_if(DB::selectOne('SELECT 1 AS x FROM brands WHERE id = ? AND deleted_at IS NULL', [$b['brand_id']]) === null, 422, 'Alguna de las marcas indicadas no existe.');
                DB::insert('INSERT INTO brand_members (tenant_id, brand_id, membership_id, access, receives_reports) VALUES (?,?,?,?,?)',
                    [$me->tenantId, $b['brand_id'], $membership, $b['access'], ($b['receives_reports'] ?? false) ? 'true' : 'false']);
            }
        }
        Audit::log('user.updated', 'membership', $membership, ['role' => $target->role_code, 'status' => $target->status], $data);

        return response()->json(['ok' => true]);
    }
}
