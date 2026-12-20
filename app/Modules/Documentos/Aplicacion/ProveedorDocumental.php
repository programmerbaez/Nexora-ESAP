<?php

namespace App\Modules\Documentos\Aplicacion;

interface ProveedorDocumental
{
    /** @param resource $flujo */
    public function escribir(string $ruta, $flujo): void;

    /** @return resource|null */
    public function leer(string $ruta);

    public function borrar(string $ruta): void;

    /** @return array{cambios: array<string, string|null>, cursor: ?string, mas: bool, autores?: array<string, string>} */
    public function listar(string $prefijo, ?string $cursor): array;
}
