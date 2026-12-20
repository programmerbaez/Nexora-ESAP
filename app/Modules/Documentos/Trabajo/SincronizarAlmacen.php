<?php

namespace App\Modules\Documentos\Trabajo;

use App\Modules\Documentos\Aplicacion\GestionAlmacenes;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SincronizarAlmacen implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 1;

    public function __construct(public readonly int $empresa, public readonly bool $notificado = false) {}

    public function uniqueId(): string
    {
        return (string) $this->empresa;
    }

    public function handle(GestionAlmacenes $gestion): void
    {
        $gestion->sincronizar($this->empresa, $this->notificado);
    }
}
