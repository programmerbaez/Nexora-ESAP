<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\AlmacenDocumental;
use ErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AlmacenEnrutado implements AlmacenDocumental
{
    public function __construct(private readonly FabricaAlmacenes $fabrica) {}

    public function guardar(int $empresa, string $blob, $flujo): void
    {
        $this->operar($empresa, 'escribir', fn ($proveedor) => $proveedor->escribir($this->ruta($empresa, $blob), $flujo));
    }

    public function texto(int $empresa, string $blob, int $limite): string
    {
        $flujo = $this->flujoVerificado($empresa, $blob);
        try {
            return (string) stream_get_contents($flujo, $limite + 1);
        } finally {
            fclose($flujo);
        }
    }

    public function huella(int $empresa, string $blob): string
    {
        $flujo = $this->operar($empresa, 'verificar', fn ($proveedor) => $proveedor->leer($this->ruta($empresa, $blob)));
        if (! is_resource($flujo)) {
            throw new ErrorAlmacen('contenido_ausente');
        }
        try {
            $huella = hash_init('sha256');
            hash_update_stream($huella, $flujo);

            return hash_final($huella);
        } finally {
            fclose($flujo);
        }
    }

    public function retiro(int $empresa, string $blob): callable
    {
        $tipo = $this->fabrica->principal($empresa);

        return function () use ($empresa, $blob, $tipo): void {
            try {
                $this->fabrica->resolver($empresa, $tipo)->borrar($this->ruta($empresa, $blob));
            } catch (ErrorAlmacen $error) {
                $this->registrarError($empresa, $tipo, 'borrar', $error);
            }
        };
    }

    public function respuesta(int $empresa, string $blob, string $nombre, string $mime, bool $previa): StreamedResponse
    {
        $flujo = $this->flujoVerificado($empresa, $blob);
        $respuesta = response()->stream(function () use ($flujo) {
            try {
                fpassthru($flujo);
            } finally {
                fclose($flujo);
            }
        }, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'; frame-ancestors 'self'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
        $alternativo = preg_replace('/[^A-Za-z0-9. _-]/', '_', Str::ascii($nombre));
        $respuesta->headers->set('Content-Disposition', $respuesta->headers->makeDisposition(
            $previa ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nombre, $alternativo ?: 'documento',
        ));

        return $respuesta;
    }

    public function flujoVerificado(int $empresa, string $blob)
    {
        $registro = DB::table('documentos_blobs')->where(['empresa_id' => $empresa, 'id' => $blob])->first();
        if (! $registro) {
            throw new ErrorAlmacen('contenido_ausente');
        }

        $flujo = $this->operar($empresa, 'leer', fn ($proveedor) => $proveedor->leer($this->ruta($empresa, $blob)));
        if (! is_resource($flujo)) {
            throw new ErrorAlmacen('contenido_ausente');
        }

        try {
            return self::verificarCopia($flujo, (int) $registro->bytes, $registro->sha256);
        } catch (ErrorAlmacen $error) {
            $this->registrarError($empresa, $this->fabrica->principal($empresa), 'verificar_lectura', $error);
            throw $error;
        }
    }

    public static function verificarCopia($flujo, int $bytes, string $huella)
    {
        $temporal = tmpfile();
        if (! $temporal) {
            fclose($flujo);
            throw new ErrorAlmacen('archivo_temporal');
        }
        try {
            try {
                $copiados = stream_copy_to_stream($flujo, $temporal, $bytes + 1);
            } catch (ErrorException) {
                throw new ErrorAlmacen('temporal', 60);
            }
            if ($copiados === false) {
                throw new ErrorAlmacen('temporal', 60);
            }
            if ($copiados !== $bytes) {
                throw new ErrorAlmacen('conflicto');
            }
            rewind($temporal);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $temporal);
            if (! hash_equals($huella, hash_final($hash))) {
                throw new ErrorAlmacen('conflicto');
            }
            rewind($temporal);

            return $temporal;
        } catch (\Throwable $error) {
            fclose($temporal);
            throw $error;
        } finally {
            fclose($flujo);
        }
    }

    private function operar(int $empresa, string $operacion, callable $accion): mixed
    {
        $tipo = $this->fabrica->principal($empresa);
        try {
            return $accion($this->fabrica->resolver($empresa, $tipo));
        } catch (ErrorAlmacen $error) {
            $this->registrarError($empresa, $tipo, $operacion, $error);
            throw $error;
        }
    }

    private function registrarError(int $empresa, string $tipo, string $operacion, ErrorAlmacen $error): void
    {
        Log::warning('Error de almacenamiento documental', ['empresa' => $empresa, 'proveedor' => $tipo, 'operacion' => $operacion, 'motivo' => $error->motivo]);
    }

    private function ruta(int $empresa, string $blob): string
    {
        if ($empresa < 1 || ! Str::isUuid($blob)) {
            throw new InvalidArgumentException('Identificador de almacenamiento inválido.');
        }

        return $this->fabrica->prefijo($empresa).'/'.$blob;
    }
}
