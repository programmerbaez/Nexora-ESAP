<?php

namespace App\Modules\Documentos\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Auditoria\ResultadoAuditoria;
use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RepositorioDocumental
{
    public function __construct(private readonly AlmacenDocumental $almacen, private readonly RegistroAuditoria $auditoria) {}

    public function limite(int $empresa): int
    {
        return (int) (DB::table('documentos_cuotas')->where('empresa_id', $empresa)->value('limite') ?? config('documentos.cuota_bytes'));
    }

    public function ocupado(int $empresa): int
    {
        return (int) DB::table('documentos_blobs')->where('empresa_id', $empresa)->sum('bytes');
    }

    private function ejecutar(AccesoDocumental $acceso, ContextoAuditoria $contexto, callable $operacion)
    {
        if ($contexto->empresa !== $acceso->empresa() || $contexto->usuario !== $acceso->usuario()) {
            throw new \InvalidArgumentException('Contexto documental inválido.');
        }

        return DB::transaction(function () use ($acceso, $operacion) {
            Empresa::query()->whereKey($acceso->empresa())->lockForUpdate()->firstOrFail();
            $membresia = $acceso->membresia->fresh();
            abort_unless($membresia && $membresia->revocada_en === null && $membresia->usuario?->hasVerifiedEmail(), 404);

            return $operacion(new AccesoDocumental($membresia));
        });
    }

    public function carpeta(AccesoDocumental $acceso, ContextoAuditoria $contexto, ?string $padre, string $nombre): string
    {
        return $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $padre, $nombre) {
            $vigente->carpeta($padre, true);
            $id = $this->crearNodo($vigente, $padre, $nombre);
            $this->registrar($contexto, AccionAuditoria::Creacion, $id, despues: ['padre_id' => $padre]);

            return $id;
        });
    }

    /** @param array<int, UploadedFile> $archivos */
    public function cargar(AccesoDocumental $acceso, ContextoAuditoria $contexto, ?string $padre, array $archivos, array $rutas, array $directorios): void
    {
        $preparados = $this->preparar($archivos, $rutas);
        $carpetas = array_map($this->segmentos(...), $directorios);
        $this->conArchivos($acceso, $contexto, function (AccesoDocumental $vigente, array &$nuevos) use ($contexto, $padre, $preparados, $carpetas) {
            $vigente->carpeta($padre, true);
            foreach ($carpetas as $ruta) {
                $this->crearRuta($vigente, $contexto, $padre, $ruta);
            }
            foreach ($preparados as $entrada) {
                $destino = $this->crearRuta($vigente, $contexto, $padre, $entrada['ruta']);
                $this->nombreLibre($vigente, $destino, $entrada['nombre']);
                $blob = $this->almacenar($vigente, $entrada, $nuevos);
                $nodo = $this->crearNodo($vigente, $destino, $entrada['nombre'], $blob->id);
                $this->registrar($contexto, AccionAuditoria::Creacion, $nodo, despues: [
                    'padre_id' => $destino, 'bytes' => $entrada['bytes'], 'estado' => $blob->estado,
                    'version' => 1, 'sha256' => $entrada['huella'], 'ruta_ids' => $this->rutaIds($vigente->empresa(), $destino),
                ]);
            }
        });
    }

    private function preparar(array $archivos, array $rutas): array
    {
        $preparados = [];
        foreach ($archivos as $indice => $archivo) {
            $ruta = $this->segmentos($rutas[$indice] ?? $archivo->getClientOriginalName());
            $nombre = array_pop($ruta);
            $mime = $archivo->getMimeType();
            $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            $bytes = $archivo->getSize();
            if (! $archivo->isValid() || ! is_int($bytes) || $bytes < 1 || $bytes > (int) config('documentos.maximo_kb') * 1024
                || ! in_array($extension, config('documentos.tipos')[$mime] ?? [], true)) {
                throw ValidationException::withMessages(["archivos.{$indice}" => 'Tipo de archivo o tamaño inválido en el elemento '.($indice + 1).'.']);
            }
            $huella = hash_file('sha256', $archivo->getPathname());
            if ($huella === false) {
                throw new RuntimeException('No se pudo verificar el contenido.');
            }
            $preparados[] = compact('archivo', 'ruta', 'nombre', 'mime', 'bytes', 'huella');
        }

        return $preparados;
    }

    private function conArchivos(AccesoDocumental $acceso, ContextoAuditoria $contexto, callable $accion): void
    {
        $nuevos = [];
        try {
            $this->ejecutar($acceso, $contexto, function ($vigente) use ($accion, &$nuevos) {
                $accion($vigente, $nuevos);
            });
        } catch (\Throwable $error) {
            foreach ($nuevos as $retirar) {
                rescue($retirar);
            }
            throw $error;
        }
    }

    private function almacenar(AccesoDocumental $vigente, array $entrada, array &$nuevos): stdClass
    {
        $blob = $this->blobs($vigente->empresa())->where('sha256', $entrada['huella'])->first();
        if ($blob?->estado === 'rechazado') {
            throw ValidationException::withMessages(['archivos' => 'Uno de los contenidos fue rechazado por seguridad.']);
        }
        if (! $blob) {
            if ($this->ocupado($vigente->empresa()) + $entrada['bytes'] > $this->limite($vigente->empresa())) {
                throw ValidationException::withMessages(['archivos' => 'La carga supera la cuota de la empresa.']);
            }
            $id = (string) Str::uuid();
            $estado = (config('documentos.cuarentena') || config('documentos.analizador.activo')) ? 'cuarentena' : 'limpio';
            $this->blobs($vigente->empresa())->insert([
                'id' => $id, 'empresa_id' => $vigente->empresa(), 'sha256' => $entrada['huella'],
                'bytes' => $entrada['bytes'], 'mime' => $entrada['mime'], 'estado' => $estado,
            ]);
            $flujo = fopen($entrada['archivo']->getPathname(), 'rb');
            if (! $flujo) {
                throw new RuntimeException('No se pudo abrir el archivo recibido.');
            }
            try {
                $nuevos[] = $this->almacen->retiro($vigente->empresa(), $id);
                $this->almacen->guardar($vigente->empresa(), $id, $flujo);
            } finally {
                if (is_resource($flujo)) {
                    fclose($flujo);
                }
            }
            $blob = (object) ['id' => $id, 'estado' => $estado];
        }

        // Comprueba también el contenido deduplicado antes de publicar un nodo.
        $verificado = $this->almacen->flujoVerificado($vigente->empresa(), $blob->id);
        fclose($verificado);

        return $blob;
    }

    public function versionar(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, array $datos): void
    {
        $this->conArchivos($acceso, $contexto, function (AccesoDocumental $vigente, array &$nuevos) use ($contexto, $id, $datos) {
            $nodo = $vigente->exigir($id, true);
            abort_unless($nodo->blob_id, 404);
            HistorialDocumental::comprobar($nodo, $datos['version']);
            $empresa = $vigente->empresa();
            $actualizacion = [];
            $cambio = $datos['cambio'];
            if (isset($datos['revisado'])) {
                $control = json_decode($nodo->control, true);
                if (! $control['periodo']) {
                    throw ValidationException::withMessages(['revisado' => 'Configura primero el periodo de revisión.']);
                }
                $control['revision'] = today()->addDays($control['periodo'])->toDateString();
                $actualizacion['control'] = json_encode($control, JSON_THROW_ON_ERROR);
                $cambio = 'Revisión periódica: '.$cambio;
            } elseif (isset($datos['control'])) {
                $control = $datos['control'];
                $personas = array_column(HistorialDocumental::personas($vigente), 'id');
                $asignados = [...($control['aprobadores'] ?? []), $control['responsable'] ?? null];
                if (array_diff(array_filter($asignados, fn ($id) => $id !== null), $personas)) {
                    throw ValidationException::withMessages(['control' => 'Selecciona integrantes activos y verificados de la empresa.']);
                }
                $control['aprobadores'] = array_map('intval', $control['aprobadores'] ?? []);
                foreach (['responsable', 'periodo'] as $campo) {
                    $control[$campo] = isset($control[$campo]) ? (int) $control[$campo] : null;
                }
                if ($control['periodo'] && empty($control['revision'])) {
                    $control['revision'] = today()->addDays($control['periodo'])->toDateString();
                }
                $actualizacion['control'] = json_encode($control, JSON_THROW_ON_ERROR);
            }
            if (isset($datos['archivo'])) {
                $entrada = $this->preparar([$datos['archivo']], [$nodo->nombre])[0];
                $blob = $this->almacenar($vigente, $entrada, $nuevos);
                $actualizacion['blob_id'] = $blob->id;
                $huella = $entrada['huella'];
                // Una revisión de bytes nunca hereda aprobación de una revisión anterior.
                if (! isset($datos['control'])) {
                    $control = json_decode($nodo->control, true);
                    if (in_array($control['estado'], ['aprobado', 'vigente'], true)) {
                        $control['estado'] = 'borrador';
                        $actualizacion['control'] = json_encode($control, JSON_THROW_ON_ERROR);
                    }
                }
            } elseif (isset($datos['restaurar'])) {
                $origen = HistorialDocumental::consulta($empresa)->where('nodo_id', $id)->where('numero', $datos['restaurar'])->firstOrFail();
                $blob = $this->blobs($empresa)->where('id', $origen->blob_id)->firstOrFail();
                if ($blob->estado !== 'limpio' || $blob->sha256 !== $origen->sha256 || $origen->numero >= $nodo->version) {
                    throw ValidationException::withMessages(['restaurar' => 'Selecciona una versión anterior válida y limpia.']);
                }
                $actualizacion['blob_id'] = $blob->id;
                $huella = $origen->sha256;
                $cambio = "Restauración de v{$origen->numero}: ".$cambio;
            }
            if (isset($huella)) {
                try {
                    $integro = hash_equals($huella, $this->almacen->huella($empresa, $actualizacion['blob_id']));
                } catch (ErrorAlmacen) {
                    $integro = false;
                }
                if (! $integro) {
                    throw ValidationException::withMessages(['version' => 'No se pudo verificar la integridad del contenido.']);
                }
            }
            if (isset($datos['control']) && in_array($datos['control']['estado'], ['aprobado', 'vigente'], true)) {
                $contenido = $this->blobs($empresa)->where('id', $actualizacion['blob_id'] ?? $nodo->blob_id)->firstOrFail();
                if ($contenido->estado !== 'limpio') {
                    throw ValidationException::withMessages(['control.estado' => 'El contenido debe superar el control de seguridad antes de su aprobación.']);
                }
                $verificado = $this->almacen->flujoVerificado($empresa, $contenido->id);
                fclose($verificado);
            }
            $vigente->consulta()->where('id', $id)->update($actualizacion);
            HistorialDocumental::registrar($vigente, $id, $cambio);
            $estadoAnterior = json_decode($nodo->control, true)['estado'];
            $estadoNuevo = isset($actualizacion['control']) ? json_decode($actualizacion['control'], true)['estado'] : $estadoAnterior;
            $accion = isset($origen) ? AccionAuditoria::Restauracion :
                (isset($datos['control']) && in_array($estadoNuevo, ['aprobado', 'vigente'], true) && $estadoNuevo !== $estadoAnterior
                    ? AccionAuditoria::Aprobacion : AccionAuditoria::Modificacion);
            $this->registrar($contexto, $accion, $id,
                ['version' => (int) $nodo->version, 'estado_documental' => $estadoAnterior],
                ['version' => $nodo->version + 1, 'estado_documental' => $estadoNuevo, ...(isset($huella) ? ['sha256' => $huella] : [])]);
        });
    }

    public function texto(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, int $numero): ?string
    {
        return $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $numero) {
            $vigente->exigir($id);
            $empresa = $vigente->empresa();
            $version = HistorialDocumental::consulta($empresa)->where('nodo_id', $id)->where('numero', $numero)->firstOrFail();
            $blob = $this->blobs($empresa)->where('id', $version->blob_id)->firstOrFail();
            if ($blob->estado !== 'limpio' || $blob->bytes > 262144 || ! in_array($blob->mime, ['text/plain', 'text/csv'], true)) {
                return null;
            }
            $texto = $this->almacen->texto($empresa, $blob->id, $blob->bytes);
            abort_unless(hash_equals($version->sha256, hash('sha256', $texto)), 409);
            $this->registrar($contexto, AccionAuditoria::Acceso, $id, despues: ['version' => $numero]);

            return mb_check_encoding($texto, 'UTF-8') ? $texto : null;
        });
    }

    public function actualizar(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, array $datos): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $datos) {
            $nodo = $vigente->exigir($id, true);
            HistorialDocumental::comprobar($nodo, $datos['version'] ?? null);
            $this->nombreLibre($vigente, $nodo->padre_id, $datos['nombre'], $id);
            $vigente->consulta()->where('id', $id)->update([
                'nombre' => $datos['nombre'], 'nombre_clave' => mb_strtolower($datos['nombre']),
                'descripcion' => $datos['descripcion'] ?? null, 'etiquetas' => $this->json($datos['etiquetas'] ?? []),
                'updated_at' => now(),
            ]);
            if ($nodo->blob_id || $nodo->nombre !== $datos['nombre']) {
                HistorialDocumental::registrar($vigente, $id, $nodo->blob_id ? 'Edición de metadatos' : 'Cambio de nombre de carpeta');
            }
            $this->registrar($contexto, AccionAuditoria::Modificacion, $id,
                ['version' => (int) $nodo->version, 'padre_id' => $nodo->padre_id],
                ['version' => (int) $nodo->version + ($nodo->blob_id ? 1 : 0), 'padre_id' => $nodo->padre_id],
                $nodo->nombre !== $datos['nombre'] ? 'renombrado' : 'administracion');
        });
    }

    public function moverOCopiar(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, ?string $destino, string $nombre, bool $copiar, ?int $version): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $destino, $nombre, $copiar, $version) {
            $nodo = $vigente->exigir($id, true);
            HistorialDocumental::comprobar($nodo, $version);
            $carpeta = $vigente->carpeta($destino, true);
            abort_if($vigente->expediente($id) !== null, 422, 'Un expediente laboral no se puede trasladar ni copiar.');
            // Un traslado o una copia puede cambiar quién hereda acceso.
            abort_unless($vigente->administrador(), 403, 'Solo un administrador puede mover o copiar contenido entre carpetas.');
            if ($carpeta && collect($vigente->ascendencia($carpeta))->contains('id', $id)) {
                throw ValidationException::withMessages(['destino' => 'Selecciona un destino externo a la carpeta de origen.']);
            }
            if (! $copiar) {
                $this->nombreLibre($vigente, $destino, $nombre, $id);
                $vigente->consulta()->where('id', $id)->update([
                    'padre_id' => $destino, 'nombre' => $nombre, 'nombre_clave' => mb_strtolower($nombre), 'updated_at' => now(),
                ]);
                HistorialDocumental::registrar($vigente, $id, 'Cambio de ubicación');
                $this->registrar($contexto, AccionAuditoria::Movimiento, $id,
                    ['padre_id' => $nodo->padre_id, 'version' => (int) $nodo->version, 'ruta_ids' => $this->rutaIds($vigente->empresa(), $nodo->padre_id)],
                    ['padre_id' => $destino, 'version' => (int) $nodo->version + ($nodo->blob_id ? 1 : 0), 'ruta_ids' => $this->rutaIds($vigente->empresa(), $destino)], 'traslado');

                return;
            }

            $copia = $this->crearNodo($vigente, $destino, $nombre, $nodo->blob_id, $nodo);
            $this->registrar($contexto, AccionAuditoria::Creacion, $copia, despues: ['padre_id' => $destino]);
            $pendientes = [$id => $copia];
            while ($pendientes !== []) {
                $original = array_key_first($pendientes);
                $nuevoPadre = $pendientes[$original];
                unset($pendientes[$original]);
                foreach ($vigente->consulta()->where('padre_id', $original)->whereNull('eliminado_en')->get() as $hijo) {
                    $nuevo = $this->crearNodo($vigente, $nuevoPadre, $hijo->nombre, $hijo->blob_id, $hijo);
                    $this->registrar($contexto, AccionAuditoria::Creacion, $nuevo, despues: ['padre_id' => $nuevoPadre]);
                    if ($hijo->blob_id === null) {
                        $pendientes[$hijo->id] = $nuevo;
                    }
                }
            }
        });
    }

    public function papelera(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, bool $restaurar): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $restaurar) {
            $nodo = $vigente->exigir($id, true, $restaurar);
            abort_if($restaurar && $nodo->eliminado_en === null, 404);
            if ($restaurar) {
                $vigente->carpeta($nodo->padre_id, true);
                $this->nombreLibre($vigente, $nodo->padre_id, $nodo->nombre, $id);
            } elseif ($nodo->blob_id === null) {
                abort_unless($vigente->administrador(), 403, 'Solo un administrador puede retirar una carpeta.');
            }
            $vigente->consulta()->where('id', $id)->update(['eliminado_en' => $restaurar ? null : now(), 'updated_at' => now()]);
            $this->registrar($contexto, $restaurar ? AccionAuditoria::Restauracion : AccionAuditoria::Eliminacion, $id,
                ['padre_id' => $nodo->padre_id, 'version' => (int) $nodo->version], ['padre_id' => $nodo->padre_id, 'version' => (int) $nodo->version], $restaurar ? 'restauracion' : 'eliminacion');
        });
    }

    public function compartir(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, int $usuario, ?string $nivel): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $usuario, $nivel) {
            abort_unless($vigente->administrador(), 403);
            $vigente->exigir($id);
            $miembro = $vigente->membresia->empresa->membresias()->activa()->where('user_id', $usuario)->first();
            if (! $miembro || $miembro->rol === 'administrador' || ! $miembro->usuario?->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['user_id' => 'Selecciona un integrante activo y verificado de la empresa.']);
            }
            $claves = ['empresa_id' => $vigente->empresa(), 'nodo_id' => $id, 'user_id' => $usuario];
            $permiso = DB::table('documentos_permisos')->where($claves);
            $anterior = $permiso->value('nivel');
            if ($nivel === null) {
                $permiso->delete();
            } else {
                $permiso->updateOrInsert($claves, ['nivel' => $nivel]);
            }
            $this->registrar($contexto, AccionAuditoria::CambioPermisos, $id,
                ['nivel' => $anterior, 'user_id' => $usuario], ['nivel' => $nivel, 'user_id' => $usuario]);
        });
    }

    public function favorito(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, bool $favorito): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $favorito) {
            $vigente->exigir($id);
            $this->personal($vigente, $id, ['favorito' => $favorito]);
            $this->registrar($contexto, AccionAuditoria::Modificacion, $id, despues: ['favorito' => $favorito]);
        });
    }

    public function responder(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, bool $previa, ?int $numero = null): StreamedResponse
    {
        $resultado = $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $previa, $numero) {
            $nodo = $vigente->exigir($id);
            $version = $numero === null ? null : HistorialDocumental::consulta($vigente->empresa())->where(['nodo_id' => $id, 'numero' => $numero])->firstOrFail();
            $blobId = $version ? $version->blob_id : $nodo->blob_id;
            $blob = $blobId ? $this->blobs($vigente->empresa())->where('id', $blobId)->first() : null;
            abort_unless($blob, 404);
            $accion = $previa ? AccionAuditoria::Acceso : AccionAuditoria::Descarga;
            $datos = ['version' => $numero ?? (int) $nodo->version, 'sha256' => $blob->sha256, 'estado' => $blob->estado];
            if ($blob->estado !== 'limpio') {
                $this->registrar($contexto, $accion, $id, despues: $datos, motivo: 'escaneo', resultado: ResultadoAuditoria::Denegado);

                return new HttpException(423, 'El contenido no está disponible por el control de seguridad.');
            }
            abort_if($previa && ! in_array($blob->mime, config('documentos.vista_previa'), true), 415, 'Este formato solo admite descarga.');
            try {
                $respuesta = $this->almacen->respuesta($vigente->empresa(), $blob->id, $nodo->nombre, $blob->mime, $previa);
            } catch (ErrorAlmacen $error) {
                $this->registrar($contexto, $accion, $id, despues: $datos, motivo: 'integridad', resultado: ResultadoAuditoria::Error);

                return $error;
            }
            $this->personal($vigente, $id, ['accedido_en' => now()]);
            $this->registrar($contexto, $accion, $id, despues: $datos);

            return $respuesta;
        });
        if ($resultado instanceof \Throwable) {
            throw $resultado;
        }

        return $resultado;
    }

    public function configurarCuota(AccesoDocumental $acceso, ContextoAuditoria $contexto, int $bytes): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $bytes) {
            abort_unless($vigente->administrador(), 403);
            if ($bytes < $this->ocupado($vigente->empresa())) {
                throw ValidationException::withMessages(['mib' => 'La cuota no puede ser inferior al uso actual.']);
            }
            $previa = $this->limite($vigente->empresa());
            DB::table('documentos_cuotas')->updateOrInsert(['empresa_id' => $vigente->empresa()], ['limite' => $bytes]);
            $this->registrar($contexto, AccionAuditoria::Modificacion, $vigente->empresa(), ['cuota' => $previa], ['cuota' => $bytes]);
        });
    }

    public function purgar(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id) {
            abort_unless($vigente->administrador(), 403);
            $raiz = $vigente->exigir($id, papelera: true);
            abort_unless($raiz->eliminado_en !== null, 404);
            $nodos = [$raiz];
            for ($indice = 0; $indice < count($nodos); $indice++) {
                foreach ($vigente->consulta()->where('padre_id', $nodos[$indice]->id)->get() as $hijo) {
                    $nodos[] = $hijo;
                }
            }

            $blobs = [];
            foreach (array_reverse($nodos) as $nodo) {
                if (DB::table('documentos_vinculos')->where(['empresa_id' => $vigente->empresa(), 'nodo_id' => $nodo->id])->exists()) {
                    throw ValidationException::withMessages(['papelera' => 'Desvincula los documentos de sus módulos antes de eliminarlos definitivamente.']);
                }
                foreach (HistorialDocumental::consulta($vigente->empresa())->where('nodo_id', $nodo->id)->pluck('blob_id') as $blob) {
                    $blobs[$blob] = true;
                }
                $vigente->consulta()->where('id', $nodo->id)->delete();
                $this->registrar($contexto, AccionAuditoria::Eliminacion, $nodo->id, ['padre_id' => $nodo->padre_id, 'version' => (int) $nodo->version], motivo: 'purga');
                if ($nodo->blob_id) {
                    $blobs[$nodo->blob_id] = true;
                }
            }
            foreach (array_keys($blobs) as $blob) {
                if (! $vigente->consulta()->where('blob_id', $blob)->exists() && ! HistorialDocumental::consulta($vigente->empresa())->where('blob_id', $blob)->exists()) {
                    $this->blobs($vigente->empresa())->where('id', $blob)->delete();
                    DB::afterCommit($this->almacen->retiro($vigente->empresa(), $blob));
                }
            }
        });
    }

    /** El módulo llamante autoriza previamente su recurso y conserva el ID de la empresa activa. */
    public function vincular(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, string $modulo, string $recurso): void
    {
        if (! preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $modulo)
            || (! preg_match('/^[1-9][0-9]{0,18}$/D', $recurso) && ! Str::isUuid($recurso))) {
            throw new \InvalidArgumentException('Referencia documental inválida.');
        }

        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $modulo, $recurso) {
            $nodo = $vigente->exigir($id);
            abort_unless($nodo->blob_id !== null, 422, 'Vincula un archivo, no una carpeta.');
            abort_if($vigente->expediente($id) !== null && $modulo !== 'talento-humano', 422, 'Un expediente laboral no puede vincularse a otro módulo.');
            $nuevo = DB::table('documentos_vinculos')->insertOrIgnore([
                'empresa_id' => $vigente->empresa(), 'nodo_id' => $id, 'modulo' => $modulo, 'recurso_id' => $recurso,
            ]);
            if ($nuevo) {
                $this->registrar($contexto, AccionAuditoria::Modificacion, $id);
            }
        });
    }

    /** El módulo llamante autoriza previamente su propio recurso. */
    public function desvincular(AccesoDocumental $acceso, ContextoAuditoria $contexto, string $id, string $modulo, string $recurso): void
    {
        $this->ejecutar($acceso, $contexto, function (AccesoDocumental $vigente) use ($contexto, $id, $modulo, $recurso) {
            $vigente->exigir($id, papelera: true);
            $eliminado = DB::table('documentos_vinculos')->where([
                'empresa_id' => $vigente->empresa(), 'nodo_id' => $id, 'modulo' => $modulo, 'recurso_id' => $recurso,
            ])->delete();
            if ($eliminado) {
                $this->registrar($contexto, AccionAuditoria::Modificacion, $id);
            }
        });
    }

    public function dictaminar(ContextoAuditoria $contexto, string $blob, string $huella, string $estado): bool
    {
        if ($contexto->usuario !== null || $contexto->origen !== 'consola' || ! in_array($estado, ['limpio', 'rechazado'], true)) {
            return false;
        }

        return DB::transaction(function () use ($contexto, $blob, $huella, $estado) {
            $empresa = $contexto->empresa;
            DB::table('empresas')->where('id', $empresa)->lockForUpdate()->first();
            $consulta = $this->blobs($empresa)->where('id', $blob)->where('estado', 'cuarentena');
            $registro = $consulta->first();
            if (! $registro || ! hash_equals($registro->sha256, $huella) || ! hash_equals($huella, $this->almacen->huella($empresa, $blob))) {
                return false;
            }

            $consulta->update(['estado' => $estado, 'escaneo_reintentar_en' => null]);
            $this->auditoria->registrar($contexto, 'documentos', $estado === 'limpio' ? AccionAuditoria::Aprobacion : AccionAuditoria::Modificacion,
                'contenido-documental', $blob, 'escaneo', ['estado' => 'cuarentena'], ['estado' => $estado, 'sha256' => $huella]);
            $nodos = DB::table('documentos_nodos')->where(['empresa_id' => $empresa, 'blob_id' => $blob])->cursor();
            foreach ($nodos as $nodo) {
                $accion = $estado === 'limpio' ? AccionAuditoria::Aprobacion : AccionAuditoria::Modificacion;
                $this->registrar($contexto, $accion, $nodo->id, ['estado' => 'cuarentena'],
                    ['estado' => $estado, 'sha256' => $huella, 'version' => (int) $nodo->version], 'escaneo');
            }

            return true;
        });
    }

    public function blobs(int $empresa)
    {
        return DB::table('documentos_blobs')->where('empresa_id', $empresa);
    }

    private function crearRuta(AccesoDocumental $acceso, ContextoAuditoria $contexto, ?string $padre, array $ruta): ?string
    {
        foreach ($ruta as $nombre) {
            $existente = $acceso->consulta()->where('padre_id', $padre)->where('nombre_clave', mb_strtolower($nombre))->whereNull('eliminado_en')->first();
            if ($existente) {
                $acceso->recordar($existente);
                $padre = $acceso->carpeta($existente->id, true)->id;
            } else {
                $creada = $this->crearNodo($acceso, $padre, $nombre);
                $this->registrar($contexto, AccionAuditoria::Creacion, $creada, despues: ['padre_id' => $padre]);
                $padre = $creada;
            }
        }

        return $padre;
    }

    public function segmentos(string $ruta): array
    {
        $segmentos = explode('/', $ruta);
        foreach ($segmentos as $segmento) {
            $this->validarNombre($segmento);
        }

        return $segmentos;
    }

    private function validarNombre(string $nombre): void
    {
        if ($nombre === '' || $nombre !== trim($nombre) || mb_strlen($nombre) > 180
            || in_array($nombre, ['.', '..'], true) || preg_match('~[<>:"/\\\\|?*\x00-\x1f\x7f]~u', $nombre) !== 0) {
            throw ValidationException::withMessages(['nombre' => 'Usa nombres sin separadores de ruta, espacios externos ni caracteres de control.']);
        }
    }

    private function nombreLibre(AccesoDocumental $acceso, ?string $padre, string $nombre, ?string $excepto = null): void
    {
        $this->validarNombre($nombre);
        if ($acceso->consulta()->where('padre_id', $padre)->where('nombre_clave', mb_strtolower($nombre))->whereNull('eliminado_en')
            ->when($excepto, fn ($consulta) => $consulta->where('id', '!=', $excepto))->exists()) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un elemento con ese nombre en la carpeta.']);
        }
    }

    private function crearNodo(AccesoDocumental $acceso, ?string $padre, string $nombre, ?string $blob = null, ?stdClass $copia = null): string
    {
        $this->nombreLibre($acceso, $padre, $nombre);
        $id = (string) Str::uuid();
        $acceso->consulta()->insert([
            'id' => $id, 'empresa_id' => $acceso->empresa(), 'padre_id' => $padre, 'blob_id' => $blob,
            'nombre' => $nombre, 'nombre_clave' => mb_strtolower($nombre), 'creador_id' => $acceso->usuario(),
            'descripcion' => $copia->descripcion ?? null, 'etiquetas' => $copia->etiquetas ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($blob) {
            HistorialDocumental::registrar($acceso, $id, $copia ? 'Copia inicial' : 'Carga inicial');
        }

        return $id;
    }

    private function json(array $etiquetas): string
    {
        return json_encode(array_values($etiquetas), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function personal(AccesoDocumental $acceso, string $id, array $valores): void
    {
        $claves = ['empresa_id' => $acceso->empresa(), 'nodo_id' => $id, 'user_id' => $acceso->usuario()];
        DB::table('documentos_personales')->upsert([[...$claves, ...$valores]], array_keys($claves), array_keys($valores));
    }

    private function rutaIds(int $empresa, ?string $padre): array
    {
        $ruta = [];
        while ($padre !== null) {
            abort_if(in_array($padre, $ruta, true), 409);
            $ruta[] = $padre;
            $padre = DB::table('documentos_nodos')->where(['empresa_id' => $empresa, 'id' => $padre])->firstOrFail()->padre_id;
        }

        return array_reverse($ruta);
    }

    private function registrar(ContextoAuditoria $contexto, AccionAuditoria $accion, int|string $id, array $antes = [], array $despues = [], string $motivo = 'administracion', ResultadoAuditoria $resultado = ResultadoAuditoria::Exito): void
    {
        $this->auditoria->registrar($contexto, 'documentos', $accion, 'documento', $id, $motivo, $antes, $despues, $resultado);
    }
}
