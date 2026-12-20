<?php

namespace App\Modules\Notificaciones\Aplicacion;

use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Calidad\Aplicacion\AmbitoCalidad;
use App\Modules\Mensajeria\Aplicacion\AmbitoComunicaciones;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class NotificacionesInternas
{
    public const TIPOS = ['mensaje', 'mencion', 'anuncio', 'aprobacion', 'calidad'];

    public function emitir(AmbitoComunicaciones $ambito, int $usuario, string $tipo, int $recurso, string $clave): void
    {
        $insertados = DB::table('com_outbox')->insertOrIgnore([
            'empresa_id' => $ambito->empresa(), 'user_id' => $usuario, 'tipo' => $tipo,
            'recurso_id' => $recurso, 'clave' => $clave, 'created_at' => now(),
        ]);
        if ($insertados && config('broadcasting.default') === 'reverb') {
            event(new ComunicacionesActualizadas($ambito->empresa(), $usuario));
        }
    }

    public function procesar(?int $empresa = null): int
    {
        $eventos = DB::table('com_outbox')->whereNull('procesado_en')
            ->when($empresa !== null, fn ($consulta) => $consulta->where('empresa_id', $empresa))
            ->orderBy('id')->limit(250)->get(['id', 'empresa_id']);
        $total = 0;
        foreach ($eventos as $referencia) {
            $total += DB::transaction(function () use ($referencia) {
                DB::table('empresas')->where('id', $referencia->empresa_id)->lockForUpdate()->firstOrFail();
                $evento = DB::table('com_outbox')->where(['empresa_id' => $referencia->empresa_id, 'id' => $referencia->id])
                    ->whereNull('procesado_en')->first();
                if (! $evento) {
                    return 0;
                }
                $preferencia = DB::table('com_preferencias')->where(['empresa_id' => $evento->empresa_id, 'user_id' => $evento->user_id])->value('silenciados');
                $silenciados = json_decode($preferencia ?? '[]', true);
                if (in_array($evento->tipo, ['aprobacion', 'calidad'], true) || ! in_array($evento->tipo, $silenciados, true)) {
                    DB::table('com_notificaciones')->insertOrIgnore([
                        'empresa_id' => $evento->empresa_id, 'user_id' => $evento->user_id, 'evento_id' => $evento->id,
                        'tipo' => $evento->tipo, 'recurso_id' => $evento->recurso_id, 'created_at' => $evento->created_at,
                    ]);
                }
                DB::table('com_outbox')->where('id', $evento->id)->update(['procesado_en' => now()]);

                return 1;
            });
        }

        return $total;
    }

    public function destino(AmbitoComunicaciones $ambito, stdClass $evento): ?array
    {
        $base = '/empresas/'.$ambito->empresa().'/comunicaciones';
        try {
            if (in_array($evento->tipo, ['mensaje', 'mencion'], true)) {
                $ambito->conversacion((int) $evento->recurso_id);

                return ['titulo' => $evento->tipo === 'mencion' ? 'Te mencionaron' : 'Nuevo mensaje', 'href' => $base.'?conversacion='.$evento->recurso_id];
            }
            if ($evento->tipo === 'anuncio') {
                $ambito->anuncio((int) $evento->recurso_id);

                return ['titulo' => 'Nuevo comunicado', 'href' => $base.'?seccion=anuncios'];
            }
            if ($evento->tipo === 'calidad') {
                $inspeccion = $ambito->tabla('cal_inspecciones')->where('id', $evento->recurso_id)->first();
                if ($inspeccion && AmbitoCalidad::permiteLote(new AmbitoOperativo($ambito->miembro), (int) $inspeccion->lote_id, 'consultar')) {
                    return ['titulo' => 'Actualización de Calidad', 'href' => '/empresas/'.$ambito->empresa().'/calidad?inspeccion='.$inspeccion->id];
                }
            }
            if ($evento->tipo === 'aprobacion') {
                $solicitud = $ambito->tabla('apr_solicitudes')->where('id', $evento->recurso_id)->first();
                if ($solicitud && $ambito->accesoAprobacion($solicitud)) {
                    return ['titulo' => 'Actualización de aprobación', 'href' => $base.'?seccion=aprobaciones'];
                }
            }
        } catch (NotFoundHttpException) {
            // La autorización pudo cambiar después de generar el evento.
        }

        return null;
    }

    public function listar(AmbitoComunicaciones $ambito, ?string $tipo = null, bool $pendientes = false, ?int $antes = null): array
    {
        return $ambito->tabla('com_notificaciones')->where('user_id', $ambito->usuario())
            ->when($tipo !== null, fn ($consulta) => $consulta->where('tipo', $tipo))
            ->when($pendientes, fn ($consulta) => $consulta->whereNull('leido_en'))
            ->when($antes !== null, fn ($consulta) => $consulta->where('id', '<', $antes))
            ->orderByDesc('id')->limit(100)->get()->map(function ($fila) use ($ambito) {
                $destino = $this->destino($ambito, $fila);

                return $destino ? [...$destino, 'id' => $fila->id, 'tipo' => $fila->tipo, 'leido' => $fila->leido_en !== null, 'fecha' => $fila->created_at] : null;
            })->filter()->values()->all();
    }

    public function leer(AmbitoComunicaciones $ambito, int $id): void
    {
        $ambito->operar(function (AmbitoComunicaciones $vigente) use ($id) {
            $consulta = $vigente->tabla('com_notificaciones')->where(['id' => $id, 'user_id' => $vigente->usuario()]);
            $evento = (clone $consulta)->firstOrFail();
            abort_unless($this->destino($vigente, $evento), 404);
            $consulta->whereNull('leido_en')->update(['leido_en' => now()]);
        });
    }

    public function preferencias(AmbitoComunicaciones $ambito, array $tipos): void
    {
        $ambito->operar(fn (AmbitoComunicaciones $vigente) => DB::table('com_preferencias')->updateOrInsert(
            ['empresa_id' => $vigente->empresa(), 'user_id' => $vigente->usuario()], ['silenciados' => json_encode($tipos, JSON_THROW_ON_ERROR)]
        ));
    }
}
