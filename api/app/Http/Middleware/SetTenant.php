<?php

namespace App\Http\Middleware;

use App\Support\Access;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * FUN-03 · Fija la agencia de la petición y la ejecuta dentro de una transacción con SET LOCAL app.tenant_id.
 * La agencia sale de la sesión (elegida tras ingresar) o, en el portal, del subdominio (resolve_tenant_id).
 * Sin agencia válida la petición se rechaza: nunca se consulta sin contexto.
 * Parámetro opcional: «agency» (solo personal de la agencia) o «client» (solo usuarios del cliente).
 */
final class SetTenant
{
    public function handle(Request $request, Closure $next, ?string $audience = null): Response
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Inicia sesión para continuar.'], 401);
        }
        $tenantId = $request->session()->get('tenant_id');

        $suffix = (string) config('plannio.urls.portal_suffix');
        $host = (string) ($request->headers->get('X-Portal-Host') ?: $request->getHost());
        if ($suffix !== '' && str_ends_with($host, $suffix) && ! in_array($host, $this->reservedHosts(), true)) {
            $resolved = DB::selectOne('SELECT resolve_tenant_id(?) AS id', [$host])->id ?? null;
            if ($resolved === null) {
                return response()->json(['message' => 'No encontramos esta agencia.'], 404);
            }
            $tenantId = $resolved;
        }

        if (! is_string($tenantId) || $tenantId === '') {
            return response()->json(['message' => 'Elige una agencia para continuar.', 'code' => 'agency_required'], 409);
        }

        return TenantContext::run($tenantId, function () use ($request, $next, $tenantId, $user, $audience) {
            $tenant = DB::selectOne('SELECT * FROM current_tenant_row()');
            $access = Access::load($tenantId, $user->id);
            if ($tenant === null || $access === null) {
                return response()->json(['message' => 'No tienes acceso a esta agencia.'], 403);
            }
            if (in_array($tenant->status, ['suspended', 'cancelled'], true)) {
                return response()->json(['message' => 'La agencia está suspendida. Escribe a soporte.', 'code' => 'agency_suspended'], 403);
            }
            if ($audience !== null && $access->audience !== $audience) {
                return response()->json(['message' => 'No tienes permiso para esta sección.'], 403);
            }
            app()->instance(Access::class, $access);
            app()->instance('tenant', $tenant);

            $response = $next($request);
            // Una respuesta de error no debe dejar cambios a medias.
            if ($response->getStatusCode() >= 500) {
                DB::rollBack();
                DB::beginTransaction();
            }

            return $response;
        });
    }

    /** @return list<string> */
    private function reservedHosts(): array
    {
        return array_values(array_filter(array_map(
            fn ($u) => parse_url((string) $u, PHP_URL_HOST) ?: null,
            [config('plannio.urls.site'), config('plannio.urls.app'), config('app.url'), config('plannio.urls.blog')]
        )));
    }
}
