<?php

namespace App\Modules\Calidad\Aplicacion;

use App\Modules\Administracion\Aplicacion\AmbitoOperativo;

final class AmbitoCalidad
{
    public static function permiteLote(AmbitoOperativo $a, int $lote, string $accion): bool
    {
        $almacenes = $a->tabla('inv_existencias')->where('lote_id', $lote)->select('almacen_id');
        $areas = $a->tabla('inv_almacenes')->whereIn('id', $almacenes)->distinct()->pluck('departamento_id');

        return $areas->isNotEmpty() && $areas->every(fn ($area) => $a->permite('calidad', $accion, (int) $area));
    }

    public static function inspecciones(AmbitoOperativo $a)
    {
        $consulta = $a->tabla('cal_inspecciones');
        if ($a->miembro->rol !== 'administrador') {
            $ajenos = $a->tabla('inv_almacenes')->where('departamento_id', '!=', $a->miembro->cargo?->departamento_id)->select('id');
            $consulta->whereNotIn('lote_id', $a->tabla('inv_existencias')->whereIn('almacen_id', $ajenos)->select('lote_id'))
                ->whereIn('lote_id', $a->tabla('inv_existencias')->whereIn('almacen_id', $a->almacenes()->select('id'))->select('lote_id'));
        }

        return $consulta;
    }
}
