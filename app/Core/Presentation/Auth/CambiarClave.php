<?php

namespace App\Core\Presentation\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final class CambiarClave implements UpdatesUserPasswords
{
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
        ])->validate();

        $user->forceFill(['password' => $input['password']])->save();
        app(RevocarSesiones::class)->todas($user, request()->session()->getId());
    }
}
