<?php

use App\Core\Presentation\Auth\SoloSesion;
use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/dashboard',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', 'auth.session', SoloSesion::class],
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor'],
    'views' => true,
    'redirects' => ['password-confirmation' => '/cuenta/seguridad'],
    'paths' => [
        'login' => '/iniciar-sesion',
        'logout' => '/cerrar-sesion',
        'password' => [
            'request' => '/recuperar-contrasena',
            'email' => '/recuperar-contrasena',
            'reset' => '/restablecer-contrasena/{token}',
            'update' => '/restablecer-contrasena',
            'confirm' => '/confirmar-contrasena',
        ],
        'verification' => [
            'notice' => '/verificar-correo',
            'verify' => '/verificar-correo/{id}/{hash}',
            'send' => '/verificar-correo/notificacion',
        ],
        'two-factor' => ['login' => '/verificar-segundo-factor'],
        'user-password' => ['update' => '/cuenta/contrasena'],
    ],
    'features' => [
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updatePasswords(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
