<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\ProveedorDocumental;
use Illuminate\Support\Facades\Storage;

final class ProveedorLocal implements ProveedorDocumental
{
    public function escribir(string $ruta, $flujo): void
    {
        if (! $this->disco()->writeStream($ruta, $flujo, ['visibility' => 'private'])) {
            throw new ErrorAlmacen('escritura');
        }
    }

    public function leer(string $ruta)
    {
        $disco = $this->disco();
        if (! $disco->exists($ruta)) {
            return null;
        }

        return $disco->readStream($ruta) ?? throw new ErrorAlmacen('lectura');
    }

    public function borrar(string $ruta): void
    {
        if (! $this->disco()->delete($ruta)) {
            throw new ErrorAlmacen('eliminacion');
        }
    }

    public function listar(string $prefijo, ?string $cursor): array
    {
        return ['cambios' => array_fill_keys($this->disco()->allFiles($prefijo), null), 'cursor' => null, 'mas' => false];
    }

    private function disco()
    {
        $nombre = config('documentos.disco');
        $opciones = config("filesystems.disks.{$nombre}", []);
        if (($opciones['driver'] ?? null) !== 'local' || $nombre === 'public' || ($opciones['visibility'] ?? null) === 'public' || ($opciones['serve'] ?? false)) {
            throw new ErrorAlmacen('disco_local_invalido');
        }

        return Storage::disk($nombre);
    }
}
