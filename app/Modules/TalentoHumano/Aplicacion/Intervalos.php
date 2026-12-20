<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use Illuminate\Support\Carbon;

final class Intervalos
{
    public static function normalizar(AmbitoTalento $ambito, string $inicio, string $fin): array
    {
        $zona = $ambito->miembro->empresa->zona_horaria;
        $desde = Carbon::createFromFormat('!Y-m-d\TH:i', $inicio, $zona);
        $hasta = Carbon::createFromFormat('!Y-m-d\TH:i', $fin, $zona);
        abort_unless($desde && $hasta && $desde->format('Y-m-d\TH:i') === $inicio && $hasta->format('Y-m-d\TH:i') === $fin && $hasta->greaterThan($desde), 422, 'El intervalo de fechas no es válido.');

        return ['inicio' => $desde->utc()->format('Y-m-d H:i:s'), 'fin' => $hasta->utc()->format('Y-m-d H:i:s')];
    }
}
