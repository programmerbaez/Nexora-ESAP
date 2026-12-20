<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use App\Core\Empresas\Aplicacion\PermisosModulo;

final class Disponibilidad
{
    /**
     * Consulta de dominio para planificar un intervalo completo. Devuelve exclusivamente
     * identificador laboral y resultado de disponibilidad/competencia, nunca expedientes.
     */
    public function consultar(AmbitoTalento $ambito, string $modulo, int $departamento, string $inicio, string $fin, ?int $competencia = null): array
    {
        abort_unless(in_array($modulo, ['produccion', 'mantenimiento', 'sst'], true), 403);
        abort_unless($ambito->activo() && (new PermisosModulo($ambito->miembro))->permite($modulo, 'consultar', $departamento), 403);
        $ambito->tabla('departamentos')->where('id', $departamento)->firstOrFail();
        $periodo = Intervalos::normalizar($ambito, $inicio, $fin);
        if ($competencia !== null) {
            $ambito->tabla('th_competencias')->where('id', $competencia)->where('activa', true)->firstOrFail();
        }
        $cargos = $ambito->tabla('cargos')->where('departamento_id', $departamento)->select('id');

        return $ambito->tabla('th_colaboradores')->whereNull('baja_en')->where('alta_en', '<=', substr($inicio, 0, 10))->whereIn('cargo_id', $cargos)->get(['id', 'cargo_id'])->map(function ($persona) use ($ambito, $periodo, $competencia, $inicio, $fin) {
            $turno = $ambito->tabla('th_turnos')->where(['colaborador_id' => $persona->id, 'cargo_id' => $persona->cargo_id])->whereNull('cancelado_en')
                ->where('inicio', '<=', $periodo['inicio'])->where('fin', '>=', $periodo['fin'])->exists();
            $ausencia = $ambito->tabla('th_ausencias')->where(['colaborador_id' => $persona->id, 'estado' => 'aprobada'])
                ->where('inicio', '<', $periodo['fin'])->where('fin', '>', $periodo['inicio'])->exists();
            $vigente = $competencia === null || $ambito->tabla('th_formaciones')->where(['colaborador_id' => $persona->id, 'competencia_id' => $competencia])
                ->whereNull('revocada_en')->where('obtenida_en', '<=', substr($inicio, 0, 10))->where(fn ($q) => $q->whereNull('vence_en')->orWhere('vence_en', '>=', substr($fin, 0, 10)))->exists();

            return ['colaborador_id' => $persona->id, 'disponible' => $turno && ! $ausencia, 'competencia_vigente' => $vigente];
        })->all();
    }
}
