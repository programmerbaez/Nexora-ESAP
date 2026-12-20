<?php

namespace App\Modules\Calidad\Presentacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Calidad\Aplicacion\AmbitoCalidad;
use App\Modules\Calidad\Aplicacion\Calidad;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class CalidadController
{
    public function __construct(private readonly Calidad $calidad, private readonly RegistroAuditoria $auditoria) {}

    private function ambito(Request $r): AmbitoOperativo
    {
        $a = new AmbitoOperativo($r->attributes->get('membresiaValidada'));
        abort_unless($a->permite('calidad', 'consultar'), 403);

        return $a;
    }

    private function contexto(Request $r, AmbitoOperativo $a): ContextoAuditoria
    {
        $area = $a->miembro->cargo?->departamento;

        return ContextoAuditoria::web($r, $a->empresa(), $area?->planta?->sede_id, $area?->id);
    }

    public function index(Request $r)
    {
        $a = $this->ambito($r);

        return Inertia::render('calidad/index', ['empresa' => $a->miembro->empresa->only('id', 'nombre'), 'usuario' => $a->usuario(), 'permisos' => ['catalogos' => $a->miembro->rol === 'administrador', 'editar' => $a->permite('calidad', 'editar'), 'aprobar' => $a->permite('calidad', 'aprobar')]]);
    }

    public function datos(Request $r)
    {
        $a = $this->ambito($r);
        $inspecciones = AmbitoCalidad::inspecciones($a)->orderByDesc('id')->limit(200)->get();
        $ids = $inspecciones->pluck('id');
        $lotes = $a->tabla('inv_lotes')->whereIn('id', $a->tabla('inv_existencias')->whereIn('almacen_id', $a->almacenes()->select('id'))->select('lote_id'))->get()
            ->filter(fn ($l) => AmbitoCalidad::permiteLote($a, (int) $l->id, 'consultar'))->values();
        $acceso = new AccesoDocumental($a->miembro);
        $decisiones = $a->tabla('cal_decisiones')->whereIn('inspeccion_id', $ids)->get()->map(function ($d) use ($acceso) {
            $nodo = $acceso->nodo($d->documento_id);
            $d->evidencia = $nodo && $acceso->nivel($nodo) && $acceso->expediente($nodo->id) === null ? ['nombre' => $nodo->nombre, 'version' => $d->documento_version, 'href' => route('empresas.documentos.version.descargar', [$acceso->empresa(), $nodo->id, $d->documento_version], false)] : null;
            unset($d->documento_id, $d->documento_version);

            return $d;
        });
        $this->auditoria->registrar($this->contexto($r, $a), 'calidad', AccionAuditoria::Acceso, 'consulta-calidad', $a->empresa(), 'procesamiento');

        return response()->json([
            'articulos' => $a->tabla('adm_articulos')->get(), 'lotes' => $lotes,
            'especificaciones' => $a->tabla('cal_especificaciones')->get()->map(function ($e) {
                $e->parametros = json_decode($e->parametros, true, 512, JSON_THROW_ON_ERROR);

                return $e;
            }), 'planes' => $a->tabla('cal_planes')->get(), 'inspecciones' => $inspecciones,
            'muestras' => $a->tabla('cal_muestras')->whereIn('inspeccion_id', $ids)->get()->map(function ($m) {
                $m->resultados = json_decode($m->resultados, true, 512, JSON_THROW_ON_ERROR);

                return $m;
            }), 'decisiones' => $decisiones, 'conformidades' => $a->tabla('cal_no_conformidades')->whereIn('inspeccion_id', $ids)->get(),
            'documentos' => $a->permite('calidad', 'aprobar') ? $acceso->consulta()->whereNotNull('blob_id')->whereNull('eliminado_en')->cursor()->filter(fn ($n) => $acceso->nivel($n) !== null && $acceso->expediente($n->id) === null)->take(100)->map(fn ($n) => ['id' => $n->id, 'nombre' => $n->nombre, 'version' => $n->version])->values()->all() : [],
            'personas' => $a->miembro->empresa->membresias()->activa()->with('usuario:id,name')->get()->filter(fn ($m) => $a->permite('calidad', 'aprobar', $m->cargo?->departamento_id) && ($m->rol === 'administrador' || $m->cargo?->departamento_id === $a->miembro->cargo?->departamento_id || $a->miembro->rol === 'administrador'))->map(fn ($m) => ['id' => $m->user_id, 'nombre' => $m->usuario?->name])->values(),
        ]);
    }

    public function especificacion(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['articulo_id' => 'required|integer|min:1', 'parametros' => 'required|array|list|min:1|max:20', 'parametros.*' => 'array:nombre,unidad,minimo,maximo', 'parametros.*.nombre' => 'required|string|max:100|distinct', 'parametros.*.unidad' => 'required|string|max:40', 'parametros.*.minimo' => 'required|string|max:14', 'parametros.*.maximo' => 'required|string|max:14']);

        return response()->json(['id' => $this->calidad->especificacion($a, $this->contexto($r, $a), $d)], 201);
    }

    public function plan(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['especificacion_id' => 'required|integer|min:1', 'muestras' => 'required|integer|between:1,100']);

        return response()->json(['id' => $this->calidad->plan($a, $this->contexto($r, $a), $d)], 201);
    }

    public function abrir(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['clave' => 'required|uuid', 'lote_id' => 'required|integer|min:1', 'plan_id' => 'required|integer|min:1']);

        return response()->json(['id' => $this->calidad->abrir($a, $this->contexto($r, $a), $d)], 201);
    }

    public function muestra(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['numero' => 'required|integer|between:1,100', 'valores' => 'required|array|list|min:1|max:20', 'valores.*' => 'required|string|max:14']);

        return response()->json(['id' => $this->calidad->muestra($a, $this->contexto($r, $a), $id, $d)], 201);
    }

    public function decidir(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['decision' => 'required|in:liberar,rechazar,cuarentena', 'motivo' => 'required|string|max:500', 'documento_id' => 'required|uuid', 'documento_version' => 'required|integer|min:1']);
        $this->calidad->decidir($a, $this->contexto($r, $a), $id, $d);

        return response()->noContent();
    }

    public function capa(Request $r, int $empresa, int $id, string $evento)
    {
        $a = $this->ambito($r);
        $d = $r->validate(match ($evento) {
            'planificar' => ['responsable_id' => 'required|integer|min:1', 'causa' => 'required|string|max:500', 'acciones' => 'required|string|max:1000', 'vence_en' => 'required|date_format:Y-m-d'],
            'verificar' => ['eficaz' => 'required|boolean', 'verificacion' => 'required|string|max:500'],
            default => [],
        });
        $this->calidad->capa($a, $this->contexto($r, $a), $id, $evento, $d);

        return response()->noContent();
    }
}
