<?php

namespace App\Modules\Notificaciones\Aplicacion;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class ComunicacionesActualizadas implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(private readonly int $empresa, private readonly int $usuario) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('empresas.'.$this->empresa.'.usuarios.'.$this->usuario);
    }

    public function broadcastAs(): string
    {
        return 'comunicaciones.actualizadas';
    }

    public function broadcastWith(): array
    {
        return ['actualizar' => true];
    }
}
