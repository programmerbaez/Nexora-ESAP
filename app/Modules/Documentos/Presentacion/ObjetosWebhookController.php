<?php

namespace App\Modules\Documentos\Presentacion;

use App\Modules\Documentos\Infraestructura\FabricaAlmacenes;
use App\Modules\Documentos\Trabajo\SincronizarAlmacen;
use Illuminate\Http\Request;

final class ObjetosWebhookController
{
    public function __invoke(Request $request, FabricaAlmacenes $fabrica, string $tipo, int $empresa)
    {
        $token = (string) config('documentos.objetos_webhook_token');
        abort_unless(strlen($token) >= 32 && hash_equals($token, (string) $request->bearerToken()), 403);
        $cuerpo = $request->getContent();
        abort_if(strlen($cuerpo) > 1048576, 413);
        $registros = data_get(json_decode($cuerpo, true), 'Records', []);
        abort_unless(is_array($registros) && count($registros) <= 1000, 400);
        if ($fabrica->principal($empresa) !== $tipo) {
            return response()->noContent();
        }

        $credenciales = $fabrica->configuracion($empresa, $tipo)->value('credenciales');
        $contenedor = $credenciales === null ? null : decrypt($credenciales)['contenedor'];
        $prefijo = $fabrica->prefijo($empresa).'/';
        foreach ($registros as $registro) {
            $clave = data_get($registro, 's3.object.key');
            if ($contenedor !== null && data_get($registro, 's3.bucket.name') === $contenedor
                && is_string($clave) && str_starts_with(urldecode($clave), $prefijo)) {
                SincronizarAlmacen::dispatch($empresa, true);
                break;
            }
        }

        return response()->noContent();
    }
}
