<?php

use App\Http\Middleware\RequireStaff;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // La visita a una página de enlaces la cuenta cualquier visitante sin sesión: no hay nada que proteger con CSRF.
        $middleware->validateCsrfTokens(except: ['api/public/l/*/view']);
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['tenant' => SetTenant::class, 'staff' => RequireStaff::class]);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'code', 'token']);
        $exceptions->render(fn (AuthenticationException $e) => response()->json(['message' => 'Inicia sesión para continuar.'], 401));
        $exceptions->render(fn (AuthorizationException $e) => response()->json(['message' => 'No tienes permiso para esta acción.'], 403));
        $exceptions->render(fn (Illuminate\Http\Exceptions\ThrottleRequestsException $e) => response()->json(['message' => 'Hiciste muchas acciones seguidas. Espera un momento y vuelve a intentar.'], 429, $e->getHeaders()));
        // Errores de reglas de la base (códigos WL…): mensaje de negocio, nunca el SQL ni datos internos.
        $exceptions->render(function (QueryException $e, Request $request) {
            $state = (string) ($e->errorInfo[0] ?? '');
            if (str_starts_with($state, 'WL')) {
                $msg = preg_match('/ERROR:\s+(.+?)(\n|$)/u', $e->getMessage(), $m) ? trim($m[1]) : 'Operación no permitida.';

                return response()->json(['message' => $msg, 'code' => $state], 422);
            }
            if ($state === '23505') {
                return response()->json(['message' => 'Ya existe un registro con esos datos.'], 409);
            }
            report($e);

            return response()->json(['message' => 'No pudimos completar la operación. Inténtalo de nuevo.'], 500);
        });
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof HttpExceptionInterface || $e instanceof Illuminate\Validation\ValidationException || $e instanceof Illuminate\Http\Exceptions\HttpResponseException) {
                return null;
            }
            if (! config('app.debug')) {
                return response()->json(['message' => 'Ocurrió un error inesperado. Inténtalo de nuevo.'], 500);
            }

            return null;
        });
    })->create();
