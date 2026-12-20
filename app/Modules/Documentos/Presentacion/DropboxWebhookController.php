<?php

namespace App\Modules\Documentos\Presentacion;

use App\Modules\Documentos\Trabajo\SincronizarAlmacen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DropboxWebhookController
{
    public function verificar(Request $request)
    {
        $reto = $request->query('challenge');
        abort_unless(is_string($reto) && preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $reto), 400);

        return response($reto)->header('Content-Type', 'text/plain')->header('X-Content-Type-Options', 'nosniff');
    }

    public function recibir(Request $request)
    {
        $secreto = config('documentos.dropbox.secreto');
        $cuerpo = $request->getContent();
        abort_if(strlen($cuerpo) > 1048576, 413);
        abort_unless($secreto && hash_equals(hash_hmac('sha256', $cuerpo, $secreto), (string) $request->header('X-Dropbox-Signature')), 403);
        $cuentas = data_get(json_decode($cuerpo, true), 'list_folder.accounts', []);
        abort_unless(is_array($cuentas) && count($cuentas) <= 1000, 400);
        $cuentas = array_filter($cuentas, fn ($cuenta) => is_string($cuenta) && strlen($cuenta) <= 255);
        foreach (DB::table('documentos_almacenes')->where('tipo', 'dropbox')->whereIn('cuenta', $cuentas)->pluck('empresa_id') as $empresa) {
            SincronizarAlmacen::dispatch((int) $empresa, true);
        }

        return response()->noContent();
    }
}
