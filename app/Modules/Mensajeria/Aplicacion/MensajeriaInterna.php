<?php

namespace App\Modules\Mensajeria\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Support\Facades\DB;

final class MensajeriaInterna
{
    public function __construct(
        private readonly NotificacionesInternas $notificaciones,
        private readonly RegistroAuditoria $auditoria,
        private readonly RepositorioDocumental $documentos,
    ) {}

    public function crear(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $datos) {
            $usuario = $vigente->usuario();
            $clave = null;
            $alcance = ['sede_id' => null, 'departamento_id' => null];
            $titulo = null;
            if ($datos['tipo'] === 'directa') {
                $otro = $vigente->persona((int) ($datos['destinatario'] ?? 0))->user_id;
                abort_if($otro === $usuario, 422);
                $ids = [$usuario, $otro];
                sort($ids);
                $clave = implode(':', $ids);
                $existente = $vigente->tabla('com_conversaciones')->where('clave_directa', $clave)->value('id');
                if ($existente) {
                    return (int) $existente;
                }
            } else {
                $alcance = $vigente->alcance($datos);
                $titulo = trim($datos['titulo'] ?? '');
                abort_if($titulo === '', 422);
                $ids = $vigente->personas()->filter(fn ($persona) => AmbitoComunicaciones::permite($persona, $alcance['sede_id'], $alcance['departamento_id']))->keys()->all();
            }

            $id = DB::table('com_conversaciones')->insertGetId([
                'empresa_id' => $vigente->empresa(), 'tipo' => $datos['tipo'], 'titulo' => $titulo, 'clave_directa' => $clave,
                'autor_id' => $usuario, ...$alcance, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($ids as $persona) {
                DB::table('com_miembros')->insert(['empresa_id' => $vigente->empresa(), 'conversacion_id' => $id, 'user_id' => $persona]);
            }
            $this->auditoria->registrar($contexto, 'mensajeria', AccionAuditoria::Creacion, 'conversacion', $id);

            return $id;
        });
    }

    public function conversaciones(AmbitoComunicaciones $ambito): array
    {
        $miembros = $ambito->tabla('com_miembros')->where('user_id', $ambito->usuario())->get()->keyBy('conversacion_id');
        $personas = $ambito->personas();

        return $ambito->tabla('com_conversaciones')->whereIn('id', $miembros->keys())->orderByDesc('updated_at')->limit(100)->get()
            ->filter(fn ($fila) => AmbitoComunicaciones::permite($ambito->miembro, $fila->sede_id, $fila->departamento_id))
            ->map(function ($fila) use ($ambito, $miembros, $personas) {
                $integrantes = $ambito->tabla('com_miembros')->where('conversacion_id', $fila->id)->pluck('user_id')
                    ->filter(fn ($id) => $personas->has($id) && AmbitoComunicaciones::permite($personas->get($id), $fila->sede_id, $fila->departamento_id))->values();

                return ['id' => $fila->id, 'tipo' => $fila->tipo, 'titulo' => $fila->titulo ?? ($personas->get($integrantes->first(fn ($id) => $id !== $ambito->usuario()))?->usuario?->name ?? 'Cuenta no disponible'),
                    'miembros' => $integrantes, 'no_leidos' => $ambito->tabla('com_mensajes')->where('conversacion_id', $fila->id)
                        ->where('autor_id', '!=', $ambito->usuario())->where('id', '>', $miembros[$fila->id]->ultimo_leido)->count()];
            })->values()->all();
    }

    public function enviar(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, int $conversacion, array $datos): int
    {
        return $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $conversacion, $datos) {
            $canal = $vigente->conversacion($conversacion);
            $previo = $vigente->tabla('com_mensajes')->where(['autor_id' => $vigente->usuario(), 'clave' => $datos['clave']])->first();
            if ($previo) {
                abort_unless((int) $previo->conversacion_id === $conversacion, 409);

                return (int) $previo->id;
            }
            $personas = $vigente->personas();
            $destinos = $vigente->tabla('com_miembros')->where('conversacion_id', $conversacion)->pluck('user_id')
                ->filter(fn ($id) => $personas->has($id) && AmbitoComunicaciones::permite($personas->get($id), $canal->sede_id, $canal->departamento_id))->values();
            $menciones = array_map('intval', $datos['menciones'] ?? []);
            abort_if(array_diff($menciones, $destinos->all()) !== [], 422);
            abort_if($canal->tipo === 'directa' && $destinos->count() !== 2, 409, 'La otra cuenta ya no está disponible.');
            $documento = $datos['documento_id'] ?? null;
            $texto = trim($datos['texto'] ?? '');
            abort_if($texto === '' && $documento === null, 422);
            $id = DB::table('com_mensajes')->insertGetId([
                'empresa_id' => $vigente->empresa(), 'conversacion_id' => $conversacion, 'autor_id' => $vigente->usuario(),
                'clave' => $datos['clave'], 'texto' => $texto, 'documento_id' => $documento, 'created_at' => now(),
            ]);
            if ($documento !== null) {
                $this->documentos->vincular(new AccesoDocumental($vigente->miembro), $contexto, $documento, 'mensajeria', (string) $id);
            }
            foreach ($destinos as $usuario) {
                if ((int) $usuario !== $vigente->usuario()) {
                    $this->notificaciones->emitir($vigente, (int) $usuario, in_array((int) $usuario, $menciones, true) ? 'mencion' : 'mensaje', $conversacion, 'mensaje:'.$id);
                }
            }
            $vigente->tabla('com_conversaciones')->where('id', $conversacion)->update(['updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'mensajeria', AccionAuditoria::Creacion, 'mensaje', $id);

            return $id;
        });
    }

    public function mensajes(AmbitoComunicaciones $ambito, int $conversacion, ?int $antes, ?int $despues): array
    {
        $ambito->conversacion($conversacion);
        $acceso = new AccesoDocumental($ambito->miembro);
        $personas = $ambito->personas();
        $consulta = $ambito->tabla('com_mensajes')->where('conversacion_id', $conversacion)
            ->when($antes !== null, fn ($q) => $q->where('id', '<', $antes))
            ->when($despues !== null, fn ($q) => $q->where('id', '>', $despues));
        $filas = $consulta->orderBy('id', $despues !== null ? 'asc' : 'desc')->limit(50)->get()->sortBy('id');

        return $filas->map(function ($fila) use ($acceso, $personas, $ambito) {
            $nodo = $fila->documento_id ? $acceso->nodo($fila->documento_id) : null;
            $adjunto = $nodo && $acceso->nivel($nodo) && $nodo->blob_id ? [
                'nombre' => $nodo->nombre, 'href' => route('empresas.documentos.descargar', [$ambito->empresa(), $nodo->id], false),
            ] : null;

            return ['id' => $fila->id, 'autor' => $personas->get($fila->autor_id)?->usuario?->name ?? 'Cuenta no disponible',
                'autor_id' => $fila->autor_id, 'texto' => $fila->texto, 'fecha' => $fila->created_at, 'adjunto' => $adjunto];
        })->values()->all();
    }

    public function leer(AmbitoComunicaciones $ambito, int $conversacion, int $mensaje): void
    {
        $ambito->operar(function (AmbitoComunicaciones $vigente) use ($conversacion, $mensaje) {
            $vigente->conversacion($conversacion);
            abort_unless($vigente->tabla('com_mensajes')->where(['conversacion_id' => $conversacion, 'id' => $mensaje])->exists(), 404);
            $vigente->tabla('com_miembros')->where(['conversacion_id' => $conversacion, 'user_id' => $vigente->usuario()])
                ->where('ultimo_leido', '<', $mensaje)->update(['ultimo_leido' => $mensaje]);
        });
    }
}
