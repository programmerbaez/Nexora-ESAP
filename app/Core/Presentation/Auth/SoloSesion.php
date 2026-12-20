<?php

namespace App\Core\Presentation\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Inertia;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class SoloSesion
{
    public function handle(Request $request, Closure $next)
    {
        $request->merge(['remember' => false]);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);
        }

        try {
            $respuesta = $request->routeIs('password.email')
                ? app(ThrottleRequests::class)->handle($request, $next, 'recuperacion')
                : $next($request);
        } catch (TransportExceptionInterface $error) {
            if (! $request->routeIs('password.email', 'verification.send')) {
                throw $error;
            }

            report($error);
            $respuesta = $request->routeIs('password.email')
                ? app(RespuestaRecuperacion::class)->toResponse($request)
                : back()->withErrors(['email' => 'No se pudo enviar el enlace. Solicita ayuda al administrador de la instalación.']);
        }

        if ($request->routeIs('logout')) {
            Inertia::clearHistory();
        }
        $respuesta->headers->set('Cache-Control', 'private, no-store');
        $respuesta->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $respuesta;
    }
}
