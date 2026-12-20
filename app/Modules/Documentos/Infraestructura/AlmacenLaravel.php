<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\AlmacenDocumental;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AlmacenLaravel implements AlmacenDocumental
{
    public function guardar(int $empresa, string $blob, $flujo): void
    {
        if (! $this->disco()->writeStream($this->ruta($empresa, $blob), $flujo, ['visibility' => 'private'])) {
            throw new RuntimeException('No se pudo guardar el contenido del archivo.');
        }
    }

    public function huella(int $empresa, string $blob): string
    {
        $flujo = $this->disco()->readStream($this->ruta($empresa, $blob));
        if (! is_resource($flujo)) {
            throw new RuntimeException('No se pudo verificar el contenido almacenado.');
        }

        try {
            $huella = hash_init('sha256');
            hash_update_stream($huella, $flujo);

            return hash_final($huella);
        } finally {
            fclose($flujo);
        }
    }

    public function retirar(int $empresa, string $blob): void
    {
        $this->disco()->delete($this->ruta($empresa, $blob));
    }

    public function respuesta(int $empresa, string $blob, string $nombre, string $mime, bool $previa): StreamedResponse
    {
        $ruta = $this->ruta($empresa, $blob);
        abort_unless($this->disco()->exists($ruta), 404);
        $cabeceras = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'; frame-ancestors 'self'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];

        return $this->disco()->response($ruta, $nombre, $cabeceras, $previa ? 'inline' : 'attachment');
    }

    private function disco()
    {
        $nombre = config('documentos.disco');
        $configuracion = config("filesystems.disks.{$nombre}", []);
        if ($nombre === 'public' || ($configuracion['visibility'] ?? null) === 'public' || ($configuracion['serve'] ?? false)) {
            throw new RuntimeException('Configura un disco privado sin publicación de archivos.');
        }

        return Storage::disk($nombre);
    }

    private function ruta(int $empresa, string $blob): string
    {
        if ($empresa < 1 || ! Str::isUuid($blob)) {
            throw new InvalidArgumentException('Identificador de almacenamiento inválido.');
        }

        return "empresas/{$empresa}/documentos/blobs/{$blob}";
    }
}
