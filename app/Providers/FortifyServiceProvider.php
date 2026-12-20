<?php

namespace App\Providers;

use App\Core\Presentation\Auth\CambiarClave;
use App\Core\Presentation\Auth\RespuestaRecuperacion;
use App\Core\Presentation\Auth\RestablecerClave;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, RespuestaRecuperacion::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, RespuestaRecuperacion::class);
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::useOrigin(config('app.url'));
        }

        Password::defaults(fn () => Password::min(12)->rules([
            function (string $atributo, mixed $valor, \Closure $fallar): void {
                if (is_string($valor) && strlen($valor) > 72) {
                    $fallar('La contraseña supera 72 bytes.');
                }
            },
        ]));
        Fortify::updateUserPasswordsUsing(CambiarClave::class);
        Fortify::resetUserPasswordsUsing(RestablecerClave::class);
        Fortify::loginView(fn () => $this->vista('ingreso'));
        Fortify::requestPasswordResetLinkView(fn () => $this->vista('recuperacion'));
        Fortify::resetPasswordView(fn (Request $request) => $this->vista('restablecimiento', [
            'correo' => is_string($request->query('email')) ? $request->query('email') : '',
            'token' => $request->route('token'),
        ]));
        Fortify::verifyEmailView(fn (Request $request) => $this->vista('verificacion', ['correo' => $request->user()->email]));
        Fortify::confirmPasswordView(fn () => $this->vista('confirmacion'));
        Fortify::twoFactorChallengeView(fn () => $this->vista('segundo-factor'));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('cuenta:'.$request->string('email')->lower().'|'.$request->ip()),
            Limit::perMinute(25)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinute(5)->by('cuenta:'.$request->session()->get('login.id', 'sin-reto')),
            Limit::perMinute(25)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('recuperacion', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }

    private function vista(string $flujo, array $propiedades = [])
    {
        return Inertia::render('cuenta/acceso', ['flujo' => $flujo, ...$propiedades]);
    }
}
