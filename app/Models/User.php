<?php

namespace App\Models;

use App\Core\Empresas\Modelos\Membresia;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

final class User extends Authenticatable implements MustVerifyEmail
{
    use Notifiable, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password', 'tema', 'formato_fecha'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'es_administrador' => 'boolean',
            'password' => 'hashed',
        ];
    }
}
