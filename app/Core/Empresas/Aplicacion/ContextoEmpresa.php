<?php

namespace App\Core\Empresas\Aplicacion;

use App\Core\Empresas\Modelos\Membresia;
use App\Models\User;
use Illuminate\Http\Request;

final class ContextoEmpresa
{
    public const SESION = 'empresa_activa_id';

    public function membresia(User $usuario, int $empresa): ?Membresia
    {
        if (! $usuario->hasVerifiedEmail()) {
            return null;
        }

        return $usuario->membresias()->activa()->where('empresa_id', $empresa)->first();
    }

    public function activa(Request $request): ?Membresia
    {
        $id = $request->session()->get(self::SESION);
        $usuario = $request->user();
        if (! is_int($id) || ! $usuario instanceof User) {
            return null;
        }

        $resultado = $this->membresia($usuario, $id);
        if (! $resultado) {
            $request->session()->forget([self::SESION, 'dashboard.sede']);
        }

        return $resultado;
    }
}
