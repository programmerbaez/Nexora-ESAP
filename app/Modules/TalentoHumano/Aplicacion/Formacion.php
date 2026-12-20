<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use Illuminate\Support\Facades\DB;

final class Formacion
{
    public function __construct(private readonly RegistroAuditoria $auditoria) {}

    public function competencia(AmbitoTalento $ambito, ContextoAuditoria $contexto, array $datos, ?int $id = null): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $datos, $id) {
            abort_unless($vigente->gestores() && $vigente->miembro->rol === 'administrador', 403);
            $codigo = mb_strtoupper(trim($datos['codigo']));
            abort_if($vigente->tabla('th_competencias')->where('codigo', $codigo)->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'La competencia ya existe.');
            $campos = ['codigo' => $codigo, 'nombre' => $datos['nombre'], 'activa' => $datos['activa'], 'updated_at' => now()];
            $previo = $id === null ? null : $vigente->tabla('th_competencias')->where('id', $id)->firstOrFail();
            if ($id === null) {
                $id = DB::table('th_competencias')->insertGetId(['empresa_id' => $vigente->empresa(), ...$campos, 'created_at' => now()]);
            } else {
                $vigente->tabla('th_competencias')->where('id', $id)->update($campos);
            }
            $this->auditoria->registrar($contexto, 'talento-humano', $previo ? AccionAuditoria::Modificacion : AccionAuditoria::Creacion, 'competencia-laboral', $id, 'administracion', despues: ['activo' => (bool) $datos['activa']]);

            return $id;
        });
    }

    public function registrar(AmbitoTalento $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $datos) {
            $persona = $vigente->colaborador((int) $datos['colaborador_id'], true);
            $competencia = $vigente->tabla('th_competencias')->where('id', $datos['competencia_id'])->where('activa', true)->firstOrFail();
            abort_if($datos['obtenida_en'] > now($vigente->miembro->empresa->zona_horaria)->toDateString() || (isset($datos['vence_en']) && $datos['vence_en'] < $datos['obtenida_en']), 422, 'Las fechas de formación no son válidas.');
            $previa = $vigente->tabla('th_formaciones')->where(['colaborador_id' => $persona->id, 'competencia_id' => $competencia->id, 'obtenida_en' => $datos['obtenida_en']])->first();
            if ($previa) {
                abort_unless($previa->vence_en === ($datos['vence_en'] ?? null) && $previa->revocada_en === null, 409);

                return (int) $previa->id;
            }
            $id = DB::table('th_formaciones')->insertGetId(['empresa_id' => $vigente->empresa(), 'colaborador_id' => $persona->id, 'competencia_id' => $competencia->id, 'obtenida_en' => $datos['obtenida_en'], 'vence_en' => $datos['vence_en'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Creacion, 'formacion-laboral', $id, 'asignacion', despues: ['activo' => true]);

            return $id;
        });
    }

    public function revocar(AmbitoTalento $ambito, ContextoAuditoria $contexto, int $id): void
    {
        $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $id) {
            $fila = $vigente->tabla('th_formaciones')->where('id', $id)->firstOrFail();
            $vigente->colaborador((int) $fila->colaborador_id, true, false);
            if ($fila->revocada_en === null) {
                $vigente->tabla('th_formaciones')->where('id', $id)->update(['revocada_en' => now(), 'updated_at' => now()]);
                $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Modificacion, 'formacion-laboral', $id, 'revocacion', ['activo' => true], ['activo' => false]);
            }
        });
    }

    public function alertas(AmbitoTalento $ambito): array
    {
        $hoy = now($ambito->miembro->empresa->zona_horaria)->startOfDay();
        $limite = $hoy->copy()->addDays(30)->toDateString();
        $personas = $ambito->colaboradores()->whereNull('baja_en')->select('id');
        $competencias = $ambito->tabla('th_competencias')->where('activa', true)->select('id');

        return $ambito->tabla('th_formaciones')->whereIn('colaborador_id', $personas)->whereIn('competencia_id', $competencias)->whereNull('revocada_en')->whereNotNull('vence_en')->where('vence_en', '<=', $limite)
            ->orderBy('vence_en')->get()->filter(function ($fila) use ($ambito, $limite) {
                return ! $ambito->tabla('th_formaciones')->where(['colaborador_id' => $fila->colaborador_id, 'competencia_id' => $fila->competencia_id])->whereNull('revocada_en')
                    ->where('obtenida_en', '>', $fila->obtenida_en)->where(fn ($q) => $q->whereNull('vence_en')->orWhere('vence_en', '>', $limite))->exists();
            })->map(fn ($fila) => ['id' => $fila->id, 'colaborador_id' => $fila->colaborador_id, 'competencia_id' => $fila->competencia_id, 'vence_en' => $fila->vence_en, 'vencida' => $fila->vence_en < $hoy->toDateString()])->values()->all();
    }
}
