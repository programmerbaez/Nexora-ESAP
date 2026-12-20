<?php

namespace App\Modules\Documentos\Trabajo;

use App\Modules\Documentos\Aplicacion\GestionAlmacenes;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class MigrarAlmacen implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $empresa, public readonly int $usuario, public readonly string $tipo, public readonly string $origen) {}

    public function handle(GestionAlmacenes $gestion): void
    {
        try {
            $gestion->administrar($this->empresa, $this->usuario, $this->tipo, 'migrar',
                fn () => $gestion->migrar($this->empresa, $this->tipo, $this->origen));
        } catch (ErrorAlmacen $error) {
            if ($error->espera > 0 && $this->attempts() < $this->tries) {
                $this->release(max($error->espera, 30 * $this->attempts()));
            }
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 403) {
                throw $error;
            }
            $gestion->registrar($this->empresa, $this->tipo, 'migrar', 'sin_autorizacion', $this->usuario);
        }
    }

    public function failed(?Throwable $error): void
    {
        app(GestionAlmacenes::class)->registrar($this->empresa, $this->tipo, 'migrar', 'interrumpido', $this->usuario);
    }
}
