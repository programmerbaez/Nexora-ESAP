<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use Illuminate\Support\Facades\DB;

final class Personal
{
    public function __construct(private readonly RegistroAuditoria $auditoria, private readonly RepositorioDocumental $documentos) {}

    public function guardar(AmbitoTalento $ambito, ContextoAuditoria $contexto, array $datos, ?int $id = null): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $datos, $id) {
            abort_unless($vigente->gestores(), 403);
            $cargo = $vigente->cargos()->where('id', $datos['cargo_id'])->firstOrFail();
            $previo = $id === null ? null : $vigente->colaborador($id, true);
            $usuario = isset($datos['user_id']) ? (int) $datos['user_id'] : null;
            if ($previo) {
                abort_unless($usuario === $previo->user_id && $previo->alta_en === $datos['alta_en'], 422, 'La cuenta y la fecha de alta son inmutables.');
                abort_if((int) $previo->cargo_id !== (int) $cargo->id && $usuario !== null && $vigente->miembro->rol !== 'administrador', 403, 'La reasignación de una cuenta requiere administrador empresarial.');
            }
            if ($usuario !== null) {
                $miembro = $vigente->miembro->empresa->membresias()->activa()->where('user_id', $usuario)->firstOrFail();
                abort_unless($miembro->usuario?->hasVerifiedEmail(), 422);
                abort_if($vigente->tabla('th_colaboradores')->where('user_id', $usuario)->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'La cuenta ya tiene un registro laboral.');
                if ($previo === null) {
                    abort_unless($miembro->cargo_id === (int) $cargo->id, 422, 'La cuenta debe estar asignada al cargo desde Organización.');
                } elseif ($miembro->cargo_id !== (int) $cargo->id) {
                    $antes = $miembro->cargo_id;
                    $miembro->update(['cargo_id' => $cargo->id]);
                    $this->auditoria->registrar($contexto, 'organizacion', AccionAuditoria::CambioPermisos, 'membresia', $miembro->id, 'asignacion', ['cargo_id' => $antes], ['cargo_id' => (int) $cargo->id]);
                }
            }
            $codigo = mb_strtoupper(trim($datos['codigo']));
            abort_if($vigente->tabla('th_colaboradores')->where('codigo', $codigo)->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'Código de colaborador duplicado.');
            $campos = ['codigo' => $codigo, 'nombre' => $datos['nombre'], 'cargo_id' => $cargo->id, 'user_id' => $usuario, 'alta_en' => $datos['alta_en'], 'updated_at' => now()];
            if ($id === null) {
                $id = DB::table('th_colaboradores')->insertGetId(['empresa_id' => $vigente->empresa(), ...$campos, 'created_at' => now()]);
            } else {
                $vigente->tabla('th_colaboradores')->where('id', $id)->update($campos);
            }
            if (! $previo || (int) $previo->cargo_id !== (int) $cargo->id) {
                $vigente->tabla('th_asignaciones')->where('colaborador_id', $id)->whereNull('fin')->update(['fin' => now(), 'updated_at' => now()]);
                DB::table('th_asignaciones')->insert(['empresa_id' => $vigente->empresa(), 'colaborador_id' => $id, 'cargo_id' => $cargo->id, 'inicio' => now(), 'created_at' => now(), 'updated_at' => now()]);
                if ($previo) {
                    $vigente->tabla('th_turnos')->where('colaborador_id', $id)->whereNull('cancelado_en')->where('fin', '>', now())->update(['cancelado_en' => now(), 'updated_at' => now()]);
                }
            }
            $this->auditoria->registrar($contexto, 'talento-humano', $previo ? AccionAuditoria::Modificacion : AccionAuditoria::Creacion, 'colaborador', $id, 'asignacion',
                $previo ? ['cargo_id' => (int) $previo->cargo_id] : [], ['cargo_id' => (int) $cargo->id, 'activo' => true]);

            return $id;
        });
    }

    public function baja(AmbitoTalento $ambito, ContextoAuditoria $contexto, int $id): void
    {
        $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $id) {
            $fila = $vigente->colaborador($id, true, false);
            abort_if($fila->user_id === $vigente->usuario(), 403, 'No puedes retirar tu propia cuenta.');
            if ($fila->baja_en !== null) {
                return;
            }
            if ($fila->user_id !== null) {
                // Revocar una cuenta empresarial es una operación reservada a su administrador.
                abort_unless($vigente->miembro->rol === 'administrador', 403);
                $miembro = $vigente->miembro->empresa->membresias()->where('user_id', $fila->user_id)->firstOrFail();
                abort_if($miembro->rol === 'administrador' && $miembro->revocada_en === null && ! $vigente->miembro->empresa->membresias()->activa()->where('rol', 'administrador')->where('id', '!=', $miembro->id)->exists(), 422);
                $miembro->update(['revocada_en' => now()]);
                $this->auditoria->registrar($contexto, 'organizacion', AccionAuditoria::CambioPermisos, 'membresia', $miembro->id, 'revocacion', despues: ['revocada' => true]);
            }
            $vigente->tabla('th_colaboradores')->where('id', $id)->update(['baja_en' => now(), 'updated_at' => now()]);
            $vigente->tabla('th_asignaciones')->where('colaborador_id', $id)->whereNull('fin')->update(['fin' => now(), 'updated_at' => now()]);
            $vigente->tabla('th_turnos')->where('colaborador_id', $id)->whereNull('cancelado_en')->where('fin', '>', now())->update(['cancelado_en' => now(), 'updated_at' => now()]);
            $vigente->tabla('th_ausencias')->where('colaborador_id', $id)->where('estado', 'pendiente')->update(['estado' => 'cancelada', 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Modificacion, 'colaborador', $id, 'revocacion', ['activo' => true], ['activo' => false]);
        });
    }

    public function expediente(AmbitoTalento $ambito, ContextoAuditoria $contexto, int $id, string $documento): int
    {
        return $ambito->operar(function (AmbitoTalento $vigente) use ($contexto, $id, $documento) {
            $vigente->colaborador($id, true, false);
            $acceso = new AccesoDocumental($vigente->miembro);
            $nodo = $acceso->exigir($documento, true);
            abort_unless($nodo->blob_id !== null && $nodo->padre_id === null, 422, 'Selecciona un archivo individual en la raíz documental.');
            $previo = $vigente->tabla('th_expedientes')->where('documento_id', $documento)->first();
            if ($previo) {
                abort_unless((int) $previo->colaborador_id === $id, 409);

                return (int) $previo->id;
            }
            abort_if($vigente->tabla('documentos_vinculos')->where('nodo_id', $documento)->exists(), 422, 'El archivo ya está vinculado a otro recurso.');
            $referencia = DB::table('th_expedientes')->insertGetId(['empresa_id' => $vigente->empresa(), 'colaborador_id' => $id, 'documento_id' => $documento, 'created_at' => now(), 'updated_at' => now()]);
            $this->documentos->vincular($acceso, $contexto, $documento, 'talento-humano', (string) $referencia);
            $this->auditoria->registrar($contexto, 'talento-humano', AccionAuditoria::Creacion, 'expediente-laboral', $referencia);

            return $referencia;
        });
    }
}
