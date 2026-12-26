<?php

namespace App\Http\Middleware;

use App\Support\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PLA-01 · Consola de la plataforma. Exige ser personal activo y, si se indica, un permiso del rol.
 * Los permisos vienen de platform_role_permissions: «*» (todo), «*.view» (auditor: solo lectura) o el código exacto.
 */
final class RequireStaff
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();
        $staff = $user ? Staff::load($user->id) : null;
        if ($staff === null) {
            return response()->json(['message' => 'No tienes permiso para esta sección.'], 403);
        }
        // PLA-01: verificación en dos pasos obligatoria para el personal (las cuentas demo aisladas quedan exentas).
        $demo = \App\Http\Controllers\AuthController::isDemoEmail($user->email) && \App\Http\Controllers\AuthController::demoEnabled();
        if (! $user->mfa_enabled && ! $demo) {
            return response()->json(['message' => 'Activa la verificación en dos pasos para entrar a la consola.', 'code' => 'mfa_setup_required'], 403);
        }
        if ($permission !== null && ! $staff->can($permission)) {
            return response()->json(['message' => 'Tu rol no permite esta acción.'], 403);
        }
        app()->instance(Staff::class, $staff);

        return $next($request);
    }
}
