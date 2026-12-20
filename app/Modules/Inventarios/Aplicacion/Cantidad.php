<?php

namespace App\Modules\Inventarios\Aplicacion;

final class Cantidad
{
    // Unidades base en milésimas; sin operaciones de coma flotante.
    public static function miles(string $valor, int $decimales): int
    {
        abort_unless(preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,3})?$/D', $valor) === 1, 422, 'Cantidad inválida.');
        [$entera, $fraccion] = array_pad(explode('.', $valor, 2), 2, '');
        abort_if(strlen(rtrim($fraccion, '0')) > $decimales, 422, 'La unidad no admite esa precisión.');
        $cantidad = (int) $entera * 1000 + (int) str_pad($fraccion, 3, '0');
        abort_unless($cantidad > 0, 422, 'La cantidad debe ser positiva.');

        return $cantidad;
    }
}
