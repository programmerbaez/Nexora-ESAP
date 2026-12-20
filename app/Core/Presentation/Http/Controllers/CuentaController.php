<?php

namespace App\Core\Presentation\Http\Controllers;

use App\Core\Presentation\Auth\RevocarSesiones;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class CuentaController
{
    public function perfil(Request $request)
    {
        $usuario = $this->usuario($request);

        return Inertia::render('cuenta/perfil', [
            'perfil' => [
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'foto' => $usuario->foto ? route('cuenta.foto', ['v' => sha1($usuario->foto)], false) : null,
                'formatoFecha' => $usuario->formato_fecha,
            ],
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function actualizar(Request $request)
    {
        $usuario = $this->usuario($request);
        $usuario->update($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'formato_fecha' => ['required', 'in:local,iso'],
        ]));

        return back()->with('status', 'Perfil y preferencias guardados.');
    }

    public function tema(Request $request)
    {
        $this->usuario($request)->update($request->validate(['tema' => ['required', 'in:claro,oscuro,automatico']]));

        return back();
    }

    public function guardarFoto(Request $request)
    {
        $usuario = $this->usuario($request);
        $request->validate(['foto' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048']]);
        $nueva = $request->file('foto')->store('perfiles/'.$usuario->id, 'local');
        abort_if($nueva === false, 500, 'No se pudo guardar la fotografía.');
        $anterior = $usuario->foto;
        try {
            $usuario->forceFill(['foto' => $nueva])->save();
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($nueva);
            throw $error;
        }
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }

        return back()->with('status', 'Fotografía actualizada.');
    }

    public function foto(Request $request)
    {
        $ruta = $this->usuario($request)->foto;
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->response($ruta, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function quitarFoto(Request $request)
    {
        $usuario = $this->usuario($request);
        if ($ruta = $usuario->foto) {
            $usuario->forceFill(['foto' => null])->save();
            Storage::disk('local')->delete($ruta);
        }

        return back()->with('status', 'Fotografía retirada.');
    }

    public function seguridad(Request $request, RevocarSesiones $sesiones)
    {
        $usuario = $this->usuario($request);
        $actual = $request->session()->getId();
        $disponible = config('session.driver') === 'database';

        return Inertia::render('cuenta/seguridad', [
            'puedeInvitar' => $usuario->can('invitar', User::class),
            'dosFactores' => [
                'activa' => $usuario->hasEnabledTwoFactorAuthentication(),
                'configurada' => $usuario->two_factor_secret !== null,
                'qr' => $usuario->two_factor_secret && ! $usuario->hasEnabledTwoFactorAuthentication()
                    ? base64_encode($usuario->twoFactorQrCodeSvg()) : null,
            ],
            'sesionesDisponibles' => $disponible,
            'formatoFecha' => $usuario->formato_fecha,
            'sesiones' => $disponible ? $sesiones->consulta($usuario)
                ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
                ->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                ->map(fn ($sesion) => [
                    'clave' => $this->claveSesion($sesion->id),
                    'actual' => hash_equals($actual, $sesion->id),
                    'ip' => $sesion->ip_address,
                    'agente' => Str::limit($sesion->user_agent ?? '', 160),
                    'actividad' => (int) $sesion->last_activity,
                ]) : [],
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function revocar(Request $request, RevocarSesiones $sesiones, string $clave)
    {
        $usuario = $this->usuario($request);
        $consulta = $sesiones->consulta($usuario)->where('id', '!=', $request->session()->getId());
        $id = $consulta->pluck('id')->first(fn (string $id) => hash_equals($this->claveSesion($id), $clave));
        abort_if($id === null, 404);
        $consulta->where('id', $id)->delete();

        return back()->with('status', 'Sesión revocada.');
    }

    public function invitar(Request $request)
    {
        Gate::authorize('invitar', User::class);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);
        }
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        ]);
        try {
            $usuario = User::create([...$datos, 'password' => Str::random(64)]);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['email' => 'Ya existe una cuenta con esta dirección.']);
        }
        try {
            $usuario->sendPasswordResetNotification(Password::broker()->createToken($usuario));
        } catch (TransportExceptionInterface) {
            return back()->withErrors(['email' => 'La cuenta se creó, pero el correo no pudo enviarse. Configura el transporte y pide al usuario solicitar un enlace desde Recuperar contraseña.']);
        }

        return back()->with('status', 'Invitación enviada. El enlace permite elegir la contraseña de la cuenta.');
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);
        Gate::authorize('administrarCuenta', $usuario);

        return $usuario;
    }

    private function claveSesion(string $id): string
    {
        return hash_hmac('sha256', $id, config('app.key'));
    }
}
