<?php

namespace App\Core\Presentation\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $usuario = $request->user();

        return [
            ...parent::share($request),
            'demostracion' => app()->environment('local'),
            'usuarioCuenta' => $usuario instanceof User ? [
                'verificado' => $usuario->hasVerifiedEmail(),
                'tema' => $usuario->tema,
            ] : null,
            'estadoCuenta' => fn () => $request->session()->get('status'),
        ];
    }
}
