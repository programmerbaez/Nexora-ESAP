<?php

namespace App\Modules\Documentos\Aplicacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Documentos\Infraestructura\AlmacenEnrutado;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use App\Modules\Documentos\Infraestructura\FabricaAlmacenes;
use App\Modules\Documentos\Infraestructura\ProveedorDropbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GestionAlmacenes
{
    public function __construct(private readonly FabricaAlmacenes $fabrica) {}

    public function administrar(int $empresa, int $usuario, string $tipo, string $operacion, callable $accion): void
    {
        try {
            $this->bloquear($empresa, function (Empresa $registro) use ($usuario, $tipo, $operacion, $accion) {
                $this->autorizar($registro, $usuario);
                $accion();
                $this->registrar($registro->id, $tipo, $operacion, 'correcto', $usuario);
            });
        } catch (ErrorAlmacen $error) {
            $this->registrar($empresa, $tipo, $operacion, $error->motivo, $usuario);
            throw $error;
        }
    }

    public function autorizar(Empresa $empresa, int $usuario): void
    {
        $membresia = $empresa->membresias()->activa()->where('user_id', $usuario)->first();
        abort_unless($membresia?->rol === 'administrador' && $membresia->usuario?->hasVerifiedEmail(), 403);
    }

    public function conectar(int $empresa, string $tipo, array $datos, ?string $cuenta = null): void
    {
        $consulta = $this->fabrica->configuracion($empresa, $tipo);
        $vigente = $consulta->first();
        if ($vigente) {
            $previos = decrypt($vigente->credenciales);
            $mismaUbicacion = $tipo === 'dropbox'
                ? $vigente->cuenta === $cuenta
                : $previos['contenedor'] === $datos['contenedor'] && $previos['region'] === $datos['region'];
            if (! $mismaUbicacion) {
                throw new ErrorAlmacen('ubicacion_distinta');
            }
        }
        try {
            $consulta->updateOrInsert(['empresa_id' => $empresa, 'tipo' => $tipo], ['credenciales' => encrypt($datos), 'cuenta' => $cuenta, 'siguiente_en' => null, 'fallos' => 0]);
        } catch (UniqueConstraintViolationException) {
            throw new ErrorAlmacen('cuenta_ya_vinculada');
        }
        $this->probar($this->fabrica->crear($empresa, $tipo, $datos), $empresa);
    }

    public function desconectar(int $empresa, string $tipo): void
    {
        if ($this->fabrica->principal($empresa) === $tipo) {
            throw new ErrorAlmacen('proveedor_principal');
        }
        $proveedor = $this->fabrica->resolver($empresa, $tipo);
        if ($proveedor instanceof ProveedorDropbox) {
            $proveedor->revocar();
        }
        $this->fabrica->configuracion($empresa, $tipo)->delete();
        $this->hallazgos($empresa, $tipo)->delete();
    }

    public function validar(int $empresa, string $tipo): void
    {
        $this->probar($this->fabrica->resolver($empresa, $tipo), $empresa);
    }

    private function probar(ProveedorDocumental $proveedor, int $empresa): void
    {
        $prefijo = $this->fabrica->prefijo($empresa);
        $proveedor->listar($prefijo, null);
        $ruta = $prefijo.'/prueba-'.Str::uuid();
        $datos = random_bytes(32);
        $flujo = tmpfile() ?: throw new ErrorAlmacen('archivo_temporal');
        $escrito = false;
        try {
            fwrite($flujo, $datos);
            rewind($flujo);
            $proveedor->escribir($ruta, $flujo);
            $escrito = true;
            fclose($this->copia($proveedor, $ruta, strlen($datos), hash('sha256', $datos)));
        } finally {
            fclose($flujo);
            if ($escrito) {
                $proveedor->borrar($ruta);
            }
        }
    }

    public function migrar(int $empresa, string $tipo, string $esperado): void
    {
        $actual = $this->fabrica->principal($empresa);
        if ($actual === $tipo) {
            return;
        }
        if ($actual !== $esperado) {
            throw new ErrorAlmacen('principal_modificado');
        }
        $origen = $this->fabrica->resolver($empresa, $actual);
        $destino = $this->fabrica->resolver($empresa, $tipo);
        $this->probar($destino, $empresa);
        foreach (DB::table('documentos_blobs')->where('empresa_id', $empresa)->lazyById(200) as $blob) {
            $ruta = $this->fabrica->prefijo($empresa).'/'.$blob->id;
            $existente = $destino->leer($ruta);
            if (is_resource($existente)) {
                fclose(AlmacenEnrutado::verificarCopia($existente, (int) $blob->bytes, $blob->sha256));

                continue;
            }
            $flujo = $this->copia($origen, $ruta, (int) $blob->bytes, $blob->sha256);
            try {
                $destino->escribir($ruta, $flujo);
            } finally {
                fclose($flujo);
            }
            fclose($this->copia($destino, $ruta, (int) $blob->bytes, $blob->sha256));
        }
        DB::table('documentos_almacenes_principales')->updateOrInsert(['empresa_id' => $empresa], ['tipo' => $tipo]);
        $this->fabrica->configuracion($empresa, $tipo)->update(['cursor' => null, 'exploracion' => null, 'siguiente_en' => null, 'fallos' => 0]);
        $this->hallazgos($empresa, $tipo)->delete();
    }

    public function restaurarAusente(int $empresa, string $tipo, int $hallazgo, string $origen): void
    {
        if ($tipo === $origen || $tipo !== $this->fabrica->principal($empresa)) {
            throw new ErrorAlmacen('origen_invalido');
        }
        $registro = $this->hallazgos($empresa, $tipo)->where('id', $hallazgo)->where('estado', 'ausente')->first();
        $blob = $registro ? $this->blob($empresa, $registro->ruta) : null;
        if (! $blob) {
            throw new ErrorAlmacen('hallazgo_invalido');
        }
        $destino = $this->fabrica->resolver($empresa, $tipo);
        if (is_resource($existente = $destino->leer($registro->ruta))) {
            fclose($existente);
            throw new ErrorAlmacen('conflicto');
        }
        $flujo = $this->copia($this->fabrica->resolver($empresa, $origen), $registro->ruta, (int) $blob->bytes, $blob->sha256);
        try {
            $destino->escribir($registro->ruta, $flujo);
        } finally {
            fclose($flujo);
        }
        fclose($this->copia($destino, $registro->ruta, (int) $blob->bytes, $blob->sha256));
        $this->hallazgos($empresa, $tipo)->where('id', $hallazgo)->update(['estado' => 'restaurado', 'updated_at' => now()]);
    }

    public function importar(int $empresa, string $tipo, int $hallazgo, string $nombre, AccesoDocumental $acceso, ContextoAuditoria $contexto): void
    {
        if ($tipo !== $this->fabrica->principal($empresa) || $tipo === 'local') {
            throw new ErrorAlmacen('origen_invalido');
        }
        $consulta = $this->hallazgos($empresa, $tipo)->where('id', $hallazgo)->whereIn('estado', ['externo', 'modificado']);
        $registro = $consulta->first();
        if (! $registro || ! str_starts_with($registro->ruta, $this->fabrica->prefijo($empresa).'/')
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[[:cntrl:]]~', $registro->ruta) || str_contains($registro->ruta, chr(92))) {
            throw new ErrorAlmacen('hallazgo_invalido');
        }
        $flujo = $this->fabrica->resolver($empresa, $tipo)->leer($registro->ruta);
        if (! is_resource($flujo)) {
            throw new ErrorAlmacen('contenido_ausente');
        }
        $temporal = tmpfile();
        if (! $temporal) {
            fclose($flujo);
            throw new ErrorAlmacen('archivo_temporal');
        }
        try {
            $limite = (int) config('documentos.maximo_kb') * 1024;
            $bytes = stream_copy_to_stream($flujo, $temporal, $limite + 1);
            if (! $bytes || $bytes > $limite) {
                throw new ErrorAlmacen('tamano_invalido');
            }
            fflush($temporal);
            $archivo = new UploadedFile(stream_get_meta_data($temporal)['uri'], $nombre, null, UPLOAD_ERR_OK, true);
            app(RepositorioDocumental::class)->cargar($acceso, $contexto, null, [$archivo], [], []);
            $consulta->update(['estado' => 'importado', 'updated_at' => now()]);
        } finally {
            fclose($flujo);
            fclose($temporal);
        }
    }

    public function sincronizar(int $empresa, bool $notificado = false): void
    {
        $this->bloquear($empresa, function () use ($empresa, $notificado) {
            $tipo = $this->fabrica->principal($empresa);
            $consulta = $this->fabrica->configuracion($empresa, $tipo);
            $conexion = $consulta->first();
            if (! $conexion || ($conexion->siguiente_en && now()->lt($conexion->siguiente_en) && (! $notificado || $conexion->fallos > 0))) {
                return;
            }
            try {
                $avance = DB::transaction(fn () => $this->reconciliar($empresa, $tipo, $conexion));
                $siguiente = $avance['continuar'] ? null : now()->addMinutes(5);
                unset($avance['continuar']);
                $consulta->update($avance + ['fallos' => 0, 'siguiente_en' => $siguiente]);
            } catch (ErrorAlmacen $error) {
                $fallos = min(8, $conexion->fallos + 1);
                $reiniciar = $error->motivo === 'cursor_reiniciado';
                $espera = $reiniciar ? 60 : max($error->espera, 60 * 2 ** ($fallos - 1));
                $consulta->update([
                    'cursor' => $reiniciar ? null : $conexion->cursor,
                    'exploracion' => $reiniciar ? null : $conexion->exploracion,
                    'fallos' => $fallos,
                    'siguiente_en' => now()->addSeconds($espera),
                ]);
                $this->registrar($empresa, $tipo, 'sincronizar', $error->motivo);
            }
        });
    }

    private function reconciliar(int $empresa, string $tipo, object $conexion): array
    {
        $proveedor = $this->fabrica->resolver($empresa, $tipo);
        $prefijo = $this->fabrica->prefijo($empresa).'/';
        $exploracion = $conexion->exploracion ? json_decode($conexion->exploracion, true, flags: JSON_THROW_ON_ERROR) : null;
        if ($conexion->cursor === null && $exploracion === null) {
            $exploracion = ['id' => (string) Str::uuid(), 'cursor' => null, 'listado' => true, 'ultimo_blob' => null, 'ultimo_externo' => 0];
        }
        if ($exploracion === null || $exploracion['listado']) {
            $pagina = $proveedor->listar(rtrim($prefijo, '/'), $exploracion['cursor'] ?? $conexion->cursor);
            foreach ($pagina['cambios'] as $ruta => $revision) {
                if (str_starts_with($ruta, $prefijo) && ! str_ends_with($ruta, '/')) {
                    $autor = $pagina['autores'][$ruta] ?? null;
                    $this->procesarCambio($empresa, $tipo, $proveedor, $ruta, $revision, $exploracion['id'] ?? null, $autor === $conexion->cuenta ? null : $autor);
                }
            }
            if ($exploracion === null) {
                return ['cursor' => $pagina['cursor'], 'exploracion' => null, 'continuar' => $pagina['mas']];
            }
            $exploracion['cursor'] = $pagina['cursor'];
            $exploracion['listado'] = $pagina['mas'];
            if ($pagina['mas']) {
                return ['cursor' => null, 'exploracion' => json_encode($exploracion, JSON_THROW_ON_ERROR), 'continuar' => true];
            }
        }

        $exploracion = $this->comprobarAusencias($empresa, $tipo, $proveedor, $prefijo, $exploracion);

        return [
            'cursor' => $tipo === 'dropbox' && $exploracion['finalizada'] ? $exploracion['cursor'] : null,
            'exploracion' => $exploracion['finalizada'] ? null : json_encode($exploracion, JSON_THROW_ON_ERROR),
            'continuar' => ! $exploracion['finalizada'],
        ];
    }

    private function procesarCambio(int $empresa, string $tipo, ProveedorDocumental $proveedor, string $ruta, ?string $revision, ?string $exploracion, ?string $autor = null): void
    {
        $consulta = $this->hallazgos($empresa, $tipo)->where('clave', hash('sha256', $ruta));
        $previo = $consulta->first();
        $blob = $this->blob($empresa, $ruta);
        if ($revision === null && ! $blob && ! $previo) {
            $patron = strtr($ruta, ['!' => '!!', '%' => '!%', '_' => '!_']).'/%';
            if ($exploracion === null && $this->hallazgos($empresa, $tipo)->whereRaw("ruta LIKE ? ESCAPE '!'", [$patron])->exists()) {
                throw new ErrorAlmacen('cursor_reiniciado');
            }

            return;
        }
        if ($revision !== null && $previo?->revision === $revision && ($blob
            ? in_array($previo->estado, ['verificado', 'revision_externa', 'modificado', 'importado'], true)
            : in_array($previo->estado, ['externo', 'importado'], true))) {
            if ($exploracion !== null) {
                $consulta->update(['exploracion' => $exploracion]);
            }

            return;
        }
        $estado = $blob
            ? $this->estado($proveedor, $ruta, $blob)
            : ($revision === null ? ($previo?->estado === 'verificado' ? 'retirado_erp' : 'retirado') : 'externo');
        if ($estado === 'verificado' && $revision !== null && $previo?->revision !== null
            && in_array($previo->estado, ['verificado', 'revision_externa'], true)) {
            $estado = 'revision_externa';
        }
        $this->anotar($empresa, $tipo, $ruta, $estado, $revision, $exploracion, $autor);
    }

    private function comprobarAusencias(int $empresa, string $tipo, ProveedorDocumental $proveedor, string $prefijo, array $exploracion): array
    {
        $blobs = DB::table('documentos_blobs')->where('empresa_id', $empresa)->when($exploracion['ultimo_blob'], fn ($consulta, $id) => $consulta->where('id', '>', $id))->orderBy('id')->limit(25)->get();
        foreach ($blobs as $blob) {
            $ruta = $prefijo.$blob->id;
            if (! $this->hallazgos($empresa, $tipo)->where('clave', hash('sha256', $ruta))->where('exploracion', $exploracion['id'])->exists()) {
                $this->anotar($empresa, $tipo, $ruta, $this->estado($proveedor, $ruta, $blob), null, $exploracion['id']);
            }
            $exploracion['ultimo_blob'] = $blob->id;
        }

        $externos = $this->hallazgos($empresa, $tipo)->whereIn('estado', ['externo', 'importado'])->where('id', '>', $exploracion['ultimo_externo'])
            ->where(fn ($consulta) => $consulta->whereNull('exploracion')->orWhere('exploracion', '!=', $exploracion['id']))
            ->orderBy('id')->limit(25)->get();
        foreach ($externos as $hallazgo) {
            $this->anotar($empresa, $tipo, $hallazgo->ruta, 'retirado', null, $exploracion['id']);
            $exploracion['ultimo_externo'] = $hallazgo->id;
        }
        $exploracion['finalizada'] = $blobs->count() < 25 && $externos->count() < 25;

        return $exploracion;
    }

    private function estado(ProveedorDocumental $proveedor, string $ruta, object $blob): string
    {
        try {
            fclose($this->copia($proveedor, $ruta, (int) $blob->bytes, $blob->sha256));

            return 'verificado';
        } catch (ErrorAlmacen $error) {
            return match ($error->motivo) {
                'contenido_ausente' => 'ausente',
                'conflicto' => 'modificado',
                default => throw $error,
            };
        }
    }

    private function copia(ProveedorDocumental $proveedor, string $ruta, int $bytes, string $huella)
    {
        $flujo = $proveedor->leer($ruta);
        if (! is_resource($flujo)) {
            throw new ErrorAlmacen('contenido_ausente');
        }

        return AlmacenEnrutado::verificarCopia($flujo, $bytes, $huella);
    }

    private function blob(int $empresa, string $ruta): ?object
    {
        $id = substr($ruta, strlen($this->fabrica->prefijo($empresa)) + 1);

        return Str::isUuid($id) ? DB::table('documentos_blobs')->where(['empresa_id' => $empresa, 'id' => $id])->first() : null;
    }

    private function anotar(int $empresa, string $tipo, string $ruta, string $estado, ?string $revision, ?string $exploracion, ?string $autor = null): void
    {
        $previo = $this->hallazgos($empresa, $tipo)->where('clave', hash('sha256', $ruta))->first();

        $origen = in_array($estado, ['verificado', 'retirado_erp'], true) ? 'erp' : 'externo';
        if ($origen === 'externo' && ($estado !== $previo?->estado || $revision !== $previo->revision)) {
            $this->registrar($empresa, $tipo, 'cambio_externo', $estado, ruta: $ruta, autor: $autor);
        }
        $this->hallazgos($empresa, $tipo)->updateOrInsert(['clave' => hash('sha256', $ruta)], [
            'empresa_id' => $empresa, 'tipo' => $tipo, 'ruta' => $ruta, 'estado' => $estado, 'revision' => $revision, 'exploracion' => $exploracion,
            'origen' => $origen, 'identidad' => $origen === 'erp' ? 'auditoria_erp' : $this->identidad($autor),
            'autor_externo' => $origen === 'erp' ? null : $autor, 'updated_at' => $previo?->estado === $estado && $previo->revision === $revision ? $previo->updated_at : now(),
        ]);
    }

    public function hallazgos(int $empresa, string $tipo)
    {
        return DB::table('documentos_hallazgos')->where(['empresa_id' => $empresa, 'tipo' => $tipo]);
    }

    private function bloquear(int $empresa, callable $accion): mixed
    {
        return DB::transaction(fn () => $accion(Empresa::query()->whereKey($empresa)->lockForUpdate()->firstOrFail()));
    }

    public function registrar(int $empresa, string $tipo, string $operacion, string $resultado, ?int $usuario = null, ?string $ruta = null, ?string $autor = null): void
    {
        DB::table('documentos_operaciones_almacen')->insert([
            'empresa_id' => $empresa, 'tipo' => $tipo, 'operacion' => $operacion, 'resultado' => $resultado,
            'usuario_id' => $usuario, 'ruta' => $ruta, 'identidad' => $ruta === null ? null : $this->identidad($autor), 'autor_externo' => $autor, 'created_at' => now(),
        ]);
    }

    private function identidad(?string $autor): string
    {
        return $autor === null ? 'no_disponible' : 'cuenta_dropbox';
    }
}
