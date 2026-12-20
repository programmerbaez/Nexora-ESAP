<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function administrarCuenta(User $actor, User $cuenta): bool
    {
        return $actor->is($cuenta);
    }

    public function invitar(User $actor): bool
    {
        return $actor->es_administrador && $actor->hasVerifiedEmail();
    }
}
