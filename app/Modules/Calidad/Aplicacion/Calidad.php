<?php

namespace App\Modules\Calidad\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use App\Modules\Inventarios\Aplicacion\Inventario;
use App\Modules\Mensajeria\Aplicacion\AmbitoComunicaciones;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Calidad
{
    public function __construct(private readonly Inventario $inventario, private readonly RegistroAuditoria $auditoria, private readonly NotificacionesInternas $avisos, private readonly RepositorioDocumental $documentos) {}

    private function insertar(AmbitoOperativo $a, string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId(['empresa_id' => $a->empresa(), ...$datos, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function auditar(ContextoAuditoria $c, string $entidad, int $id, AccionAuditoria $accion, array $datos): void
    {
        $this->auditoria->registrar($c, 'calidad', $accion, $entidad, $id, 'procesamiento', [], $datos);
    }

    private function decimal(string $valor): int
    {
        abort_unless(preg_match('/^-?[0-9]{1,9}(?:\.[0-9]{1,3})?$/D', $valor), 422, 'Valor decimal inválido (máximo tres decimales).');
        [$entero, $fraccion] = array_pad(explode('.', ltrim($valor, '-'), 2), 2, '');
        $miles = (int) $entero * 1000 + (int) str_pad($fraccion, 3, '0');

        return str_starts_with($valor, '-') ? -$miles : $miles;
    }

    public function especificacion(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            abort_unless($a->miembro->rol === 'administrador' && $a->permite('calidad', 'aprobar'), 403);
            $a->tabla('adm_articulos')->where('id', $d['articulo_id'])->where('activo', true)->firstOrFail();
            $parametros = [];
            foreach ($d['parametros'] as $p) {
                $minimo = $this->decimal($p['minimo']);
                $maximo = $this->decimal($p['maximo']);
                abort_if($minimo > $maximo, 422, 'Límites invertidos.');
                $parametros[] = ['nombre' => $p['nombre'], 'unidad' => $p['unidad'], 'minimo' => $minimo, 'maximo' => $maximo];
            }
            $version = (int) $a->tabla('cal_especificaciones')->where('articulo_id', $d['articulo_id'])->max('version') + 1;
            $id = $this->insertar($a, 'cal_especificaciones', ['articulo_id' => $d['articulo_id'], 'version' => $version, 'parametros' => json_encode($parametros, JSON_THROW_ON_ERROR)]);
            $this->auditar($c, 'especificacion', $id, AccionAuditoria::Creacion, ['version' => $version]);

            return $id;
        });
    }

    public function plan(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            abort_unless($a->miembro->rol === 'administrador' && $a->permite('calidad', 'aprobar'), 403);
            $a->tabla('cal_especificaciones')->where('id', $d['especificacion_id'])->firstOrFail();
            $version = (int) $a->tabla('cal_planes')->where('especificacion_id', $d['especificacion_id'])->max('version') + 1;
            $id = $this->insertar($a, 'cal_planes', [...$d, 'version' => $version]);
            $this->auditar($c, 'plan-inspeccion', $id, AccionAuditoria::Creacion, ['version' => $version]);

            return $id;
        });
    }

    private function inspeccion(AmbitoOperativo $a, int $id, string $accion): stdClass
    {
        $i = AmbitoCalidad::inspecciones($a)->where('id', $id)->firstOrFail();
        abort_unless(AmbitoCalidad::permiteLote($a, (int) $i->lote_id, $accion), 403);

        return $i;
    }

    private function avisar(AmbitoOperativo $a, int $id, int $lote, string $evento): void
    {
        $com = new AmbitoComunicaciones($a->miembro);
        foreach ($com->personas() as $persona) {
            if (AmbitoCalidad::permiteLote(new AmbitoOperativo($persona), $lote, 'consultar')) {
                $this->avisos->emitir($com, (int) $persona->user_id, 'calidad', $id, 'calidad:'.$id.':'.$evento);
            }
        }
    }

    public function abrir(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            $lote = $a->tabla('inv_lotes')->where('id', $d['lote_id'])->firstOrFail();
            abort_unless(AmbitoCalidad::permiteLote($a, (int) $lote->id, 'editar') && $a->permite('calidad', 'crear'), 403);
            $plan = $a->tabla('cal_planes')->where('id', $d['plan_id'])->firstOrFail();
            $spec = $a->tabla('cal_especificaciones')->where('id', $plan->especificacion_id)->firstOrFail();
            abort_unless($spec->articulo_id === $lote->articulo_id, 422);
            $previa = $a->tabla('cal_inspecciones')->where('clave', $d['clave'])->first();
            if ($previa) {
                abort_unless((int) $previa->lote_id === (int) $lote->id && (int) $previa->plan_id === (int) $plan->id, 409);

                return (int) $previa->id;
            }
            abort_unless((int) $spec->version === (int) $a->tabla('cal_especificaciones')->where('articulo_id', $lote->articulo_id)->max('version')
                && (int) $plan->version === (int) $a->tabla('cal_planes')->where('especificacion_id', $spec->id)->max('version'), 422, 'Utilice la versión vigente del plan y especificación.');
            $ultima = $a->tabla('cal_inspecciones')->where('lote_id', $lote->id)->orderByDesc('id')->first();
            if ($ultima) {
                abort_unless(in_array($ultima->estado, ['liberada', 'cuarentena'], true), 409, 'Existe una inspección sin disposición o el lote fue rechazado.');
                abort_if($a->tabla('cal_no_conformidades')->where('inspeccion_id', $ultima->id)->where('estado', '!=', 'cerrada')->exists(), 409, 'Complete la CAPA antes de reinspeccionar.');
                abort_unless(AmbitoCalidad::permiteLote($a, (int) $lote->id, 'aprobar'), 403);
            }
            $orden = $a->tabla('prod_ordenes')->where('lote_id', $lote->id)->where('estado', 'cerrada')->value('id');
            $this->inventario->estadoCalidad($a, $c, (int) $lote->id, 'retenido');
            $id = $this->insertar($a, 'cal_inspecciones', [...$d, 'orden_id' => $orden]);
            $this->auditar($c, 'inspeccion', $id, AccionAuditoria::Creacion, ['lote_id' => $lote->id]);
            $this->avisar($a, $id, (int) $lote->id, 'apertura');

            return $id;
        });
    }

    public function muestra(AmbitoOperativo $a, ContextoAuditoria $c, int $id, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $id, $d) {
            $i = $this->inspeccion($a, $id, 'editar');
            abort_unless($i->estado === 'abierta', 409);
            $plan = $a->tabla('cal_planes')->where('id', $i->plan_id)->firstOrFail();
            $spec = $a->tabla('cal_especificaciones')->where('id', $plan->especificacion_id)->firstOrFail();
            $parametros = json_decode($spec->parametros, true, 512, JSON_THROW_ON_ERROR);
            abort_unless($d['numero'] <= $plan->muestras && count($d['valores']) === count($parametros), 422);
            $resultados = [];
            $conforme = true;
            foreach ($parametros as $n => $p) {
                $valor = $this->decimal($d['valores'][$n]);
                $cumple = $valor >= $p['minimo'] && $valor <= $p['maximo'];
                $resultados[] = ['parametro' => $n, 'valor' => $valor, 'conforme' => $cumple];
                $conforme = $conforme && $cumple;
            }
            $json = json_encode($resultados, JSON_THROW_ON_ERROR);
            $previa = $a->tabla('cal_muestras')->where(['inspeccion_id' => $id, 'numero' => $d['numero']])->first();
            if ($previa) {
                abort_unless($previa->resultados === $json && (int) $previa->actor_id === $a->usuario(), 409);

                return (int) $previa->id;
            }
            $muestra = $this->insertar($a, 'cal_muestras', ['inspeccion_id' => $id, 'actor_id' => $a->usuario(), 'numero' => $d['numero'], 'resultados' => $json, 'conforme' => $conforme]);
            $this->auditar($c, 'muestra', $muestra, AccionAuditoria::Creacion, ['inspeccion' => $id, 'conforme' => $conforme]);
            if (! $conforme && ! $a->tabla('cal_no_conformidades')->where('inspeccion_id', $id)->exists()) {
                $nc = $this->insertar($a, 'cal_no_conformidades', ['inspeccion_id' => $id]);
                $this->auditar($c, 'no-conformidad', $nc, AccionAuditoria::Creacion, ['inspeccion' => $id]);
                $this->avisar($a, $id, (int) $i->lote_id, 'no-conformidad');
            }

            return $muestra;
        });
    }

    public function decidir(AmbitoOperativo $a, ContextoAuditoria $c, int $id, array $d): void
    {
        $a->operar(function (AmbitoOperativo $a) use ($c, $id, $d) {
            $i = $this->inspeccion($a, $id, 'aprobar');
            abort_unless($i->estado === 'abierta', 409);
            $plan = $a->tabla('cal_planes')->where('id', $i->plan_id)->firstOrFail();
            $muestras = $a->tabla('cal_muestras')->where('inspeccion_id', $id);
            if ($d['decision'] === 'liberar') {
                abort_unless((clone $muestras)->count() === (int) $plan->muestras && ! (clone $muestras)->where('conforme', false)->exists(), 422, 'Requiere todas las muestras conformes.');
            }
            $acceso = new AccesoDocumental($a->miembro);
            $nodo = $acceso->exigir($d['documento_id']);
            abort_unless($nodo->blob_id !== null && $acceso->expediente($nodo->id) === null, 422);
            $version = $a->tabla('documentos_versiones')->where(['nodo_id' => $nodo->id, 'numero' => $d['documento_version']])->firstOrFail();
            abort_unless($a->tabla('documentos_blobs')->where(['id' => $version->blob_id, 'estado' => 'limpio'])->exists(), 422, 'La evidencia no está disponible.');
            [$estado, $lote] = match ($d['decision']) {
                'liberar' => ['liberada', 'disponible'],
                'rechazar' => ['rechazada', 'rechazado'],
                'cuarentena' => ['cuarentena', 'retenido'],
            };
            $this->inventario->estadoCalidad($a, $c, (int) $i->lote_id, $lote);
            $decision = $this->insertar($a, 'cal_decisiones', ['inspeccion_id' => $id, 'actor_id' => $a->usuario(), ...$d]);
            $this->documentos->vincular($acceso, $c, $nodo->id, 'calidad', (string) $decision);
            $a->tabla('cal_inspecciones')->where('id', $id)->update(['estado' => $estado, 'updated_at' => now()]);
            if ($estado === 'rechazada' && ! $a->tabla('cal_no_conformidades')->where('inspeccion_id', $id)->exists()) {
                $nc = $this->insertar($a, 'cal_no_conformidades', ['inspeccion_id' => $id]);
                $this->auditar($c, 'no-conformidad', $nc, AccionAuditoria::Creacion, ['inspeccion' => $id]);
            }
            $this->auditar($c, 'decision', $decision, AccionAuditoria::Aprobacion, ['inspeccion' => $id, 'estado' => $estado]);
            $this->avisar($a, $id, (int) $i->lote_id, $estado);
        });
    }

    public function capa(AmbitoOperativo $a, ContextoAuditoria $c, int $id, string $evento, array $d): void
    {
        $a->operar(function (AmbitoOperativo $a) use ($c, $id, $evento, $d) {
            $nc = $a->tabla('cal_no_conformidades')->where('id', $id)->firstOrFail();
            $i = $this->inspeccion($a, (int) $nc->inspeccion_id, $evento === 'ejecutar' ? 'editar' : 'aprobar');
            $cambios = match ($evento) {
                'planificar' => $this->planCapa($a, $nc, $i, $d),
                'ejecutar' => $this->ejecutarCapa($a, $nc),
                'verificar' => $this->verificarCapa($a, $nc, $d),
                'cerrar' => $this->cerrarCapa($nc, $i),
            };
            $a->tabla('cal_no_conformidades')->where('id', $id)->update([...$cambios, 'updated_at' => now()]);
            $this->insertar($a, 'cal_capa_eventos', ['no_conformidad_id' => $id, 'actor_id' => $a->usuario(), 'evento' => $evento, 'datos' => json_encode($d, JSON_THROW_ON_ERROR)]);
            $this->auditar($c, 'no-conformidad', $id, AccionAuditoria::Modificacion, ['estado' => $cambios['estado']]);
        });
    }

    private function planCapa(AmbitoOperativo $a, stdClass $nc, stdClass $i, array $d): array
    {
        abort_unless(in_array($nc->estado, ['abierta', 'ineficaz'], true), 409);
        $persona = (new AmbitoComunicaciones($a->miembro))->persona((int) $d['responsable_id']);
        abort_unless(AmbitoCalidad::permiteLote(new AmbitoOperativo($persona), (int) $i->lote_id, 'editar'), 422);

        return [...$d, 'estado' => 'planificada', 'ejecutada_en' => null, 'verificada_en' => null, 'verificacion' => null, 'verificador_id' => null];
    }

    private function ejecutarCapa(AmbitoOperativo $a, stdClass $nc): array
    {
        abort_unless($nc->estado === 'planificada', 409);
        abort_unless((int) $nc->responsable_id === $a->usuario(), 403);

        return ['estado' => 'ejecutada', 'ejecutada_en' => now()];
    }

    private function verificarCapa(AmbitoOperativo $a, stdClass $nc, array $d): array
    {
        abort_unless($nc->estado === 'ejecutada', 409);
        abort_if((int) $nc->responsable_id === $a->usuario(), 403, 'La verificación requiere una persona distinta del responsable.');

        return ['estado' => $d['eficaz'] ? 'verificada' : 'ineficaz', 'verificada_en' => now(), 'verificacion' => $d['verificacion'], 'verificador_id' => $a->usuario()];
    }

    private function cerrarCapa(stdClass $nc, stdClass $i): array
    {
        abort_unless($nc->estado === 'verificada' && $nc->verificada_en && $i->estado !== 'abierta', 409, 'Se requiere verificación eficaz y disposición del lote.');

        return ['estado' => 'cerrada', 'cerrada_en' => now()];
    }
}
