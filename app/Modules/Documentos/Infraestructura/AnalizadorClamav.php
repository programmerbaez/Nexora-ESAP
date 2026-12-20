<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\AnalizadorDocumental;
use Symfony\Component\Process\Process;

final class AnalizadorClamav implements AnalizadorDocumental
{
    public function analizar($flujo): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'nexora-');
        if ($ruta === false) {
            return 'error';
        }

        try {
            $destino = fopen($ruta, 'wb');
            if ($destino === false) {
                return 'error';
            }
            try {
                $esperados = fstat($flujo)['size'] ?? null;
                $copiados = stream_copy_to_stream($flujo, $destino);
                if ($copiados === false || $copiados !== $esperados || $copiados < 1 || ! fflush($destino)) {
                    return 'error';
                }
            } finally {
                fclose($destino);
            }
            // No se utiliza un shell ni nombres provenientes de usuarios.
            $proceso = new Process([
                config('documentos.analizador.ejecutable'), '--no-summary', '--alert-exceeds-max=yes', '--alert-encrypted=yes', $ruta,
            ]);
            $proceso->setTimeout(max(5, min(300, (int) config('documentos.analizador.tiempo'))));
            $proceso->disableOutput();
            $codigo = $proceso->run();

            return match ($codigo) {
                0 => 'limpio',
                1 => 'rechazado',
                default => 'error',
            };
        } catch (\Throwable) {
            return 'error';
        } finally {
            unlink($ruta);
        }
    }
}
