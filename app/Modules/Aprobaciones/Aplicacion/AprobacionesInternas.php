<?php

namespace App\Modules\Aprobaciones\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Modelos\Membresia;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use App\Modules\Mensajeria\Aplicacion\AmbitoComunicaciones;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class AprobacionesInternas
{
    public function __construct(
        private readonly NotificacionesInternas $notificaciones,
        private readonly RegistroAuditoria $auditoria,
        private readonly RepositorioDocumental $documentos,
    ) {}

    public static function puedeAprobar(Membresia $miembro): bool
    {
        return $miembro->rol === 'administrador' || (bool) $miembro->cargo?->dashboard_aprueba;
    }

    public function plantilla(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $datos) {
            abort_unless($vigente->admin(), 403);
            $pasos = array_map('intval', $datos['pasos']);
            foreach ($pasos as $persona) {
                abort_unless(self::puedeAprobar($vigente->persona($persona)), 422, 'El asignado no tiene permiso de aprobación.');
            }
            $version = 1 + (int) $vigente->tabla('apr_plantillas')->where('nombre', $datos['nombre'])->max('version');
            $id = DB::table('apr_plantillas')->insertGetId([
                'empresa_id' => $vigente->empresa(), 'autor_id' => $vigente->usuario(),
                'nombre' => $datos['nombre'], 'version' => $version, 'pasos' => json_encode($pasos, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
            $this->auditoria->registrar($contexto, 'aprobaciones', AccionAuditoria::Creacion, 'plantilla', $id, despues: ['version' => $version]);

            return $id;
        });
    }

    public function solicitar(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $datos) {
            $plantilla = $vigente->tabla('apr_plantillas')->where('id', $datos['plantilla_id'])->firstOrFail();
            $pasos = json_decode($plantilla->pasos, true);
            abort_if(in_array($vigente->usuario(), $pasos, true), 422, 'El solicitante no puede aprobar su propia solicitud.');
            $documento = $datos['documento_id'] ?? null;
            $version = null;
            if ($documento !== null) {
                $nodo = (new AccesoDocumental($vigente->miembro))->exigir($documento);
                abort_unless($nodo->blob_id !== null, 422);
                $version = (int) $nodo->version;
            }
            foreach ($pasos as $persona) {
                $aprobador = $vigente->persona($persona);
                abort_unless(self::puedeAprobar($aprobador), 422, 'El asignado ya no puede aprobar.');
                if ($documento !== null) {
                    (new AccesoDocumental($aprobador))->exigir($documento);
                }
            }
            $id = DB::table('apr_solicitudes')->insertGetId([
                'empresa_id' => $vigente->empresa(), 'autor_id' => $vigente->usuario(), 'plantilla_id' => $plantilla->id,
                'titulo' => $datos['titulo'], 'estado' => 'pendiente', 'paso' => 1, 'vence_en' => now()->addDays((int) $datos['dias']),
                'documento_id' => $documento, 'documento_version' => $version, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($documento !== null) {
                $this->documentos->vincular(new AccesoDocumental($vigente->miembro), $contexto, $documento, 'aprobaciones', (string) $id);
            }
            $this->notificaciones->emitir($vigente, $pasos[0], 'aprobacion', $id, "solicitud:{$id}:1");
            $this->auditoria->registrar($contexto, 'aprobaciones', AccionAuditoria::Creacion, 'solicitud', $id, despues: ['estado' => 'pendiente', 'paso' => 1]);

            return $id;
        });
    }

    public function decidir(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, int $id, array $datos): void
    {
        $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $id, $datos) {
            $consulta = $vigente->tabla('apr_solicitudes')->where('id', $id);
            $fila = (clone $consulta)->firstOrFail();
            abort_unless($vigente->accesoAprobacion($fila), 404);
            $pasos = json_decode($vigente->tabla('apr_plantillas')->where('id', $fila->plantilla_id)->value('pasos'), true);
            $paso = (int) $datos['paso'];
            abort_unless($pasos[$paso - 1] ?? null, 422);
            abort_unless($pasos[$paso - 1] === $vigente->usuario() && $fila->autor_id !== $vigente->usuario() && self::puedeAprobar($vigente->miembro), 403);
            $previa = $vigente->tabla('apr_decisiones')->where(['solicitud_id' => $id, 'paso' => $paso])->first();
            if ($previa) {
                abort_unless($previa->actor_id === $vigente->usuario() && $previa->decision === $datos['decision'] && $previa->motivo === $datos['motivo'], 409);

                return;
            }
            abort_unless($fila->estado === 'pendiente' && $paso === (int) $fila->paso && Carbon::parse($fila->vence_en)->isFuture(), 409);
            if ($fila->documento_id !== null) {
                $nodo = (new AccesoDocumental($vigente->miembro))->exigir($fila->documento_id);
                abort_unless((int) $nodo->version === (int) $fila->documento_version, 409, 'La revisión documental cambió.');
                if ($datos['decision'] === 'aprobar') {
                    abort_unless(DB::table('documentos_blobs')->where(['empresa_id' => $vigente->empresa(), 'id' => $nodo->blob_id, 'estado' => 'limpio'])->exists(), 423);
                }
            }
            DB::table('apr_decisiones')->insert([
                'empresa_id' => $vigente->empresa(), 'solicitud_id' => $id, 'actor_id' => $vigente->usuario(), 'paso' => $paso,
                'decision' => $datos['decision'], 'motivo' => $datos['motivo'], 'created_at' => now(),
            ]);
            $estado = $datos['decision'] === 'rechazar' ? 'rechazada' : ($paso === count($pasos) ? 'aprobada' : 'pendiente');
            $siguiente = $estado === 'pendiente' ? $paso + 1 : $paso;
            $consulta->update(['estado' => $estado, 'paso' => $siguiente, 'updated_at' => now()]);
            if ($estado === 'pendiente') {
                $this->notificaciones->emitir($vigente, $pasos[$siguiente - 1], 'aprobacion', $id, "solicitud:{$id}:{$siguiente}");
            }
            $this->notificaciones->emitir($vigente, $fila->autor_id, 'aprobacion', $id, "decision:{$id}:{$paso}");
            $this->auditoria->registrar($contexto, 'aprobaciones', AccionAuditoria::Aprobacion, 'solicitud', $id, 'aprobacion',
                ['estado' => 'pendiente', 'paso' => $paso], ['estado' => $estado, 'paso' => $siguiente, 'decision' => $datos['decision']]);
        });
    }

    public function vencer(): int
    {
        $total = 0;
        foreach (DB::table('apr_solicitudes')->where('estado', 'pendiente')->where('vence_en', '<=', now())->limit(250)->get() as $referencia) {
            $total += DB::transaction(function () use ($referencia) {
                DB::table('empresas')->where('id', $referencia->empresa_id)->lockForUpdate()->first();
                $consulta = DB::table('apr_solicitudes')->where(['empresa_id' => $referencia->empresa_id, 'id' => $referencia->id, 'estado' => 'pendiente'])->where('vence_en', '<=', now());
                if (! (clone $consulta)->exists()) {
                    return 0;
                }
                $consulta->update(['estado' => 'vencida', 'updated_at' => now()]);
                $contexto = new ContextoAuditoria((int) $referencia->empresa_id, null, null, null, (string) Str::uuid(), 'consola');
                $this->auditoria->registrar($contexto, 'aprobaciones', AccionAuditoria::Modificacion, 'solicitud', $referencia->id, 'procesamiento', ['estado' => 'pendiente'], ['estado' => 'vencida']);
                $autor = Membresia::where(['empresa_id' => $referencia->empresa_id, 'user_id' => $referencia->autor_id])->first();
                if ($autor) {
                    $this->notificaciones->emitir(new AmbitoComunicaciones($autor), $autor->user_id, 'aprobacion', (int) $referencia->id, 'vencida:'.$referencia->id);
                }

                return 1;
            });
        }

        return $total;
    }

    public function listar(AmbitoComunicaciones $ambito): array
    {
        $plantillas = $ambito->tabla('apr_plantillas')->orderByDesc('id')->get()->keyBy('id');
        $personas = $ambito->personas();
        $solicitudes = $ambito->tabla('apr_solicitudes')->orderByDesc('id')->cursor()->filter(fn ($fila) => $ambito->accesoAprobacion($fila))->take(100);
        $acceso = new AccesoDocumental($ambito->miembro);

        return [
            'plantillas' => $plantillas->map(fn ($fila) => ['id' => $fila->id, 'nombre' => $fila->nombre, 'version' => $fila->version,
                'pasos' => json_decode($fila->pasos, true)])->values()->all(),
            'solicitudes' => $solicitudes->map(function (stdClass $fila) use ($ambito, $plantillas, $personas, $acceso) {
                $pasos = json_decode($plantillas[$fila->plantilla_id]->pasos, true);
                $nodo = $fila->documento_id ? $acceso->nodo($fila->documento_id) : null;

                return ['id' => $fila->id, 'titulo' => $fila->titulo, 'estado' => $fila->estado, 'paso' => $fila->paso,
                    'vence_en' => $fila->vence_en, 'plantilla' => $plantillas[$fila->plantilla_id]->nombre.' v'.$plantillas[$fila->plantilla_id]->version,
                    'documento' => $nodo && $acceso->nivel($nodo) ? ['nombre' => $nodo->nombre, 'version' => $fila->documento_version,
                        'href' => route('empresas.documentos.descargar', [$ambito->empresa(), $nodo->id], false)] : null,
                    'puede_decidir' => $fila->estado === 'pendiente' && Carbon::parse($fila->vence_en)->isFuture() && $pasos[$fila->paso - 1] === $ambito->usuario()
                        && $fila->autor_id !== $ambito->usuario() && self::puedeAprobar($ambito->miembro),
                    'historial' => $ambito->tabla('apr_decisiones')->where('solicitud_id', $fila->id)->orderBy('paso')->get()
                        ->map(fn ($decision) => ['paso' => $decision->paso, 'decision' => $decision->decision, 'motivo' => $decision->motivo,
                            'actor' => $personas->get($decision->actor_id)?->usuario?->name ?? 'Cuenta no disponible', 'fecha' => $decision->created_at])->all()];
            })->values()->all(),
        ];
    }
}
