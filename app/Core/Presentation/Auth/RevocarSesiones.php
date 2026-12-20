<?php

namespace App\Core\Presentation\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RevocarSesiones
{
    public function consulta(User $usuario): Builder
    {
        abort_unless(config('session.driver') === 'database', 503, 'La gestión de sesiones requiere almacenamiento en base de datos.');

        return DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $usuario->getAuthIdentifier());
    }

    public function todas(User $usuario, ?string $excepto = null): void
    {
        if (config('session.driver') === 'database') {
            $this->consulta($usuario)->when($excepto, fn (Builder $consulta) => $consulta->where('id', '!=', $excepto))->delete();
        }

        $usuario->setRememberToken(Str::random(60));
        $usuario->save();
    }
}
