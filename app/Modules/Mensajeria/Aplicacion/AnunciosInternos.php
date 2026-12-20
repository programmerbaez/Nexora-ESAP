<?php

namespace App\Modules\Mensajeria\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Support\Facades\DB;

final class AnunciosInternos
{
    public function __construct(private readonly NotificacionesInternas $notificaciones, private readonly RegistroAuditoria $auditoria) {}

    public function publicar(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoComunicaciones $vigente) use ($datos, $contexto) {
            $alcance = $vigente->alcance($datos);
            $personas = $vigente->personas()->filter(fn ($persona) => AmbitoComunicaciones::permite($persona, $alcance['sede_id'], $alcance['departamento_id']));
            $id = DB::table('com_anuncios')->insertGetId([
                'empresa_id' => $vigente->empresa(), 'autor_id' => $vigente->usuario(), ...$alcance,
                'titulo' => $datos['titulo'], 'texto' => $datos['texto'], 'prioridad' => $datos['prioridad'],
                'confirmar' => $datos['confirmar'], 'created_at' => now(),
            ]);
            foreach ($personas as $persona) {
                DB::table('com_destinatarios')->insert(['empresa_id' => $vigente->empresa(), 'anuncio_id' => $id, 'user_id' => $persona->user_id]);
                if ($persona->user_id !== $vigente->usuario()) {
                    $this->notificaciones->emitir($vigente, $persona->user_id, 'anuncio', $id, 'anuncio:'.$id);
                }
            }
            $this->auditoria->registrar($contexto, 'mensajeria', AccionAuditoria::Creacion, 'anuncio', $id);

            return $id;
        });
    }

    public function listar(AmbitoComunicaciones $ambito): array
    {
        $destinos = $ambito->tabla('com_destinatarios')->where('user_id', $ambito->usuario())->get()->keyBy('anuncio_id');

        return $ambito->tabla('com_anuncios')->whereIn('id', $destinos->keys())->orderByDesc('id')->limit(100)->get()
            ->filter(fn ($fila) => AmbitoComunicaciones::permite($ambito->miembro, $fila->sede_id, $fila->departamento_id))
            ->map(fn ($fila) => [
                'id' => $fila->id, 'titulo' => $fila->titulo, 'texto' => $fila->texto, 'prioridad' => $fila->prioridad,
                'confirmar' => (bool) $fila->confirmar, 'leido' => $destinos[$fila->id]->leido_en !== null, 'fecha' => $fila->created_at,
                ...($ambito->admin() ? ['destinatarios' => $ambito->tabla('com_destinatarios')->where('anuncio_id', $fila->id)->count(),
                    'confirmaciones' => $ambito->tabla('com_destinatarios')->where('anuncio_id', $fila->id)->whereNotNull('leido_en')->count()] : []),
            ])->values()->all();
    }

    public function leer(AmbitoComunicaciones $ambito, ContextoAuditoria $contexto, int $id): void
    {
        $ambito->operar(function (AmbitoComunicaciones $vigente) use ($contexto, $id) {
            $vigente->anuncio($id);
            $actualizado = $vigente->tabla('com_destinatarios')->where(['anuncio_id' => $id, 'user_id' => $vigente->usuario()])
                ->whereNull('leido_en')->update(['leido_en' => now()]);
            if ($actualizado) {
                $this->auditoria->registrar($contexto, 'mensajeria', AccionAuditoria::Acceso, 'anuncio', $id, 'consulta');
            }
        });
    }
}
