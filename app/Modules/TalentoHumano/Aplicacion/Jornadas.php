<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use Illuminate\Support\Facades\DB;

final class Jornadas
{
    public function __construct(private readonly RegistroAuditoria $auditoria) {}

    public function turno(AmbitoTalento $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $datos) {
            $persona = $vigente->colaborador((int) $datos['colaborador_id'], true);
            $periodo = Intervalos::normalizar($vigente, $datos['inicio'], $datos['fin']);
            abort_if(substr($datos['inicio'], 0, 10) < $persona->alta_en, 422, 'El turno es anterior al alta.');
            abort_if($vigente->tabla('th_turnos')->where('colaborador_id', $persona->id)->whereNull('cancelado_en')
                ->where('inicio', '<', $periodo['fin'])->where('fin', '>', $periodo['inicio'])->exists(), 422, 'El turno se superpone a otro.');
            abort_if($vigente->tabla('th_ausencias')->where('colaborador_id', $persona->id)->where('estado', 'aprobada')
                ->where('inicio', '<', $periodo['fin'])->where('fin', '>', $periodo['inicio'])->exists(), 422, 'Existe una ausencia aprobada.');
            $id = DB::table('th_turnos')->insertGetId(['empresa_id' => $vigente->empresa(), 'colaborador_id' => $persona->id, 'cargo_id' => $persona->cargo_id, ...$periodo, 'created_at' => now(), 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Creacion, 'turno-laboral', $id, 'asignacion');

            return $id;
        });
    }

    public function cancelarTurno(AmbitoTalento $ambito, ContextoAuditoria $contexto, int $id): void
    {
        $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $id) {
            $turno = $vigente->tabla('th_turnos')->where('id', $id)->firstOrFail();
            $vigente->colaborador((int) $turno->colaborador_id, true);
            if ($turno->cancelado_en === null) {
                $vigente->tabla('th_turnos')->where('id', $id)->update(['cancelado_en' => now(), 'updated_at' => now()]);
                $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Modificacion, 'turno-laboral', $id, 'correccion');
            }
        });
    }

    public function ausencia(AmbitoTalento $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $datos) {
            $persona = $vigente->colaborador((int) $datos['colaborador_id']);
            $periodo = Intervalos::normalizar($vigente, $datos['inicio'], $datos['fin']);
            abort_if(substr($datos['inicio'], 0, 10) < $persona->alta_en, 422);
            $previa = $vigente->tabla('th_ausencias')->where('clave', $datos['clave'])->first();
            if ($previa) {
                abort_unless((int) $previa->solicitante_id === $vigente->usuario() && $previa->colaborador_id === $persona->id && $previa->inicio === $periodo['inicio'] && $previa->fin === $periodo['fin'], 409);

                return (int) $previa->id;
            }
            abort_if($vigente->tabla('th_ausencias')->where('colaborador_id', $persona->id)->whereIn('estado', ['pendiente', 'aprobada'])
                ->where('inicio', '<', $periodo['fin'])->where('fin', '>', $periodo['inicio'])->exists(), 422, 'El intervalo coincide con una ausencia existente.');
            $id = DB::table('th_ausencias')->insertGetId(['empresa_id' => $vigente->empresa(), 'colaborador_id' => $persona->id, 'solicitante_id' => $vigente->usuario(), 'clave' => $datos['clave'], 'estado' => 'pendiente', ...$periodo, 'created_at' => now(), 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Creacion, 'ausencia-laboral', $id, 'solicitud', despues: ['estado' => 'pendiente']);

            return $id;
        });
    }

    public function decidir(AmbitoTalento $ambito, ContextoAuditoria $contexto, int $id, string $decision, string $motivo): void
    {
        $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $id, $decision, $motivo) {
            $fila = $vigente->tabla('th_ausencias')->where('id', $id)->firstOrFail();
            $persona = $vigente->colaborador((int) $fila->colaborador_id, true);
            abort_if($fila->solicitante_id === $vigente->usuario() || $persona->user_id === $vigente->usuario(), 403, 'La decisión requiere otro gestor autorizado.');
            $estado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
            if ($fila->estado === $estado && $fila->decisor_id === $vigente->usuario() && decrypt($fila->motivo_decision) === $motivo) {
                return;
            }
            abort_unless($fila->estado === 'pendiente', 409);
            if ($estado === 'aprobada') {
                abort_if($vigente->tabla('th_ausencias')->where('colaborador_id', $persona->id)->where('estado', 'aprobada')
                    ->where('inicio', '<', $fila->fin)->where('fin', '>', $fila->inicio)->exists(), 422, 'Existe otra ausencia aprobada para el intervalo.');
            }
            $vigente->tabla('th_ausencias')->where('id', $id)->update(['estado' => $estado, 'decisor_id' => $vigente->usuario(), 'motivo_decision' => encrypt($motivo), 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Aprobacion, 'ausencia-laboral', $id, 'aprobacion', ['estado' => 'pendiente'], ['estado' => $estado]);
        });
    }
}
