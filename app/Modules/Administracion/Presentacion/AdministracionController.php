<?php

namespace App\Modules\Administracion\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Administracion\Aplicacion\CatalogosOperativos;
use App\Modules\Compras\Aplicacion\Solicitudes;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Inventarios\Aplicacion\Inventario;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class AdministracionController
{
    public function __construct(private readonly CatalogosOperativos $catalogos, private readonly Inventario $inventario, private readonly Solicitudes $solicitudes) {}

    public function index(Request $request)
    {
        $ambito = $this->ambito($request);

        return Inertia::render('administracion/index', [
            'empresa' => $ambito->miembro->empresa->only('id', 'nombre'), 'usuario' => $ambito->usuario(),
            'permisos' => [
                'catalogos' => $ambito->catalogos(), 'compras' => $ambito->permite('compras', 'consultar'),
                'solicitar' => $ambito->permite('compras', 'crear'), 'decidir' => $ambito->permite('compras', 'aprobar'),
                'recibir' => $ambito->permite('compras', 'editar'), 'inventario' => $ambito->permite('inventarios', 'consultar'),
                'mover' => $ambito->permite('inventarios', 'editar'), 'revertir' => $ambito->permite('inventarios', 'aprobar'),
            ],
        ]);
    }

    public function datos(Request $request)
    {
        $ambito = $this->ambito($request);
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'antes' => ['nullable', 'integer', 'min:1']]);
        $departamentos = $ambito->miembro->empresa->departamentos()->when($ambito->miembro->rol !== 'administrador', fn ($q) => $q->whereKey($ambito->miembro->cargo?->departamento_id));
        $almacenes = $ambito->almacenes()->orderBy('nombre')->get();
        $inventario = $ambito->permite('inventarios', 'consultar');
        $compras = $ambito->permite('compras', 'consultar');
        $almacenIds = $almacenes->pluck('id');
        $existencias = $inventario || $compras ? $ambito->tabla('inv_existencias')->whereIn('almacen_id', $almacenIds)->orderBy('id')->get() : collect();
        $acceso = new AccesoDocumental($ambito->miembro);
        $solicitudes = $compras ? $ambito->tabla('compras_solicitudes')->whereIn('almacen_id', $almacenIds)->orderByDesc('id')->limit(200)->get()->map(function ($fila) use ($acceso) {
            $nodo = $fila->documento_id ? $acceso->nodo($fila->documento_id) : null;
            $fila->documento = $nodo && $acceso->nivel($nodo) ? ['nombre' => $nodo->nombre, 'href' => route('empresas.documentos.descargar', [$acceso->empresa(), $nodo->id], false)] : null;
            unset($fila->documento_id);

            return $fila;
        }) : [];
        $busqueda = str_replace(['%', '_', '\\'], '', $filtros['q'] ?? '');
        $catalogos = [];
        foreach (CatalogosOperativos::TABLAS as $clave => $tabla) {
            $catalogos[$clave] = ($clave === 'almacenes' ? $ambito->almacenes() : $ambito->tabla($tabla))->orderBy('nombre')->get();
        }

        return response()->json([
            ...$catalogos, 'departamentos' => $departamentos->get(['id', 'nombre']),
            'centros' => $ambito->tabla('centros_costos')->whereIn('departamento_id', (clone $departamentos)->select('id'))->get(['id', 'nombre', 'departamento_id']),
            'existencias' => $existencias,
            'lotes' => $ambito->tabla('inv_lotes')->whereIn('id', $existencias->pluck('lote_id'))->get(),
            'solicitudes' => $solicitudes,
            'movimientos' => $inventario ? $ambito->tabla('inv_movimientos')->whereIn('existencia_id', $existencias->pluck('id'))
                ->when($busqueda !== '', fn ($q) => $q->whereLike('tipo', '%'.$busqueda.'%'))
                ->when(isset($filtros['antes']), fn ($q) => $q->where('id', '<', $filtros['antes']))->orderByDesc('id')->limit(100)->get() : [],
            'documentos' => $compras ? $acceso->consulta()->whereNotNull('blob_id')->whereNull('eliminado_en')->orderBy('nombre')->cursor()
                ->filter(fn ($nodo) => $acceso->nivel($nodo) !== null)->take(150)->map(fn ($nodo) => ['id' => $nodo->id, 'nombre' => $nodo->nombre])->values()->all() : [],
            'personas' => $ambito->miembro->empresa->membresias()->with('usuario:id,name')->get(['user_id'])->map(fn ($m) => ['id' => $m->user_id, 'nombre' => $m->usuario?->name])->values(),
        ]);
    }

    public function catalogo(Request $request, int $empresa, string $catalogo, ?int $id = null)
    {
        $ambito = $this->ambito($request);
        abort_unless(isset(CatalogosOperativos::TABLAS[$catalogo]), 404);
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:40'], 'nombre' => ['required', 'string', 'max:160'], 'activo' => ['required', 'boolean'],
            ...match ($catalogo) {
                'proveedores' => ['identificacion' => ['required', 'string', 'max:40']],
                'unidades' => ['decimales' => ['required', 'integer', 'between:0,3']],
                'articulos' => ['unidad_id' => ['required', 'integer', 'min:1'], 'tipo' => ['required', 'in:insumo,producto,repuesto']],
                'almacenes' => ['departamento_id' => ['required', 'integer', 'min:1']],
            },
        ]);

        return response()->json(['id' => $this->catalogos->guardar($ambito, $this->contexto($request, $ambito), $catalogo, $datos, $id)], $id === null ? 201 : 200);
    }

    public function solicitar(Request $request)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate([
            'clave' => ['required', 'uuid'], 'tipo' => ['required', 'in:compra,insumo'], 'almacen_id' => ['required', 'integer', 'min:1'],
            'articulo_id' => ['required', 'integer', 'min:1'], 'proveedor_id' => ['nullable', 'integer', 'min:1'],
            'centro_costo_id' => ['nullable', 'integer', 'min:1'], 'cantidad' => ['required', 'string', 'max:13'],
            'motivo' => ['required', 'string', 'max:500'], 'documento_id' => ['nullable', 'uuid'],
        ]);

        return response()->json(['id' => $this->solicitudes->crear($ambito, $this->contexto($request, $ambito), $datos)], 201);
    }

    public function decidir(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['decision' => ['required', 'in:aprobar,rechazar'], 'motivo' => ['required', 'string', 'max:500']]);
        $this->solicitudes->decidir($ambito, $this->contexto($request, $ambito), $id, $datos['decision'], $datos['motivo']);

        return response()->noContent();
    }

    public function cumplir(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['clave' => ['required', 'uuid'], 'motivo' => ['required', 'string', 'max:500'], 'lote' => ['nullable', 'string', 'max:80'], 'vence_en' => ['nullable', 'date_format:Y-m-d'], 'existencia_id' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['id' => $this->solicitudes->cumplir($ambito, $this->contexto($request, $ambito), $id, $datos)], 201);
    }

    public function revertir(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['clave' => ['required', 'uuid'], 'motivo' => ['required', 'string', 'max:500']]);

        return response()->json(['id' => $this->solicitudes->revertir($ambito, $this->contexto($request, $ambito), $id, $datos)], 201);
    }

    public function mover(Request $request)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate([
            'clave' => ['required', 'uuid'], 'motivo' => ['required', 'string', 'max:500'], 'existencia_id' => ['required', 'integer', 'min:1'],
            'tipo' => ['required', 'in:reserva,consumo,liberacion,consumo-reservado,retorno,reversion'], 'cantidad' => ['required', 'string', 'max:13'], 'referencia_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(['id' => $this->inventario->mover($ambito, $this->contexto($request, $ambito), 'inventarios', (int) $datos['existencia_id'], $datos['tipo'], $datos['cantidad'], $datos['clave'], $datos['motivo'], isset($datos['referencia_id']) ? (int) $datos['referencia_id'] : null)], 201);
    }

    private function ambito(Request $request): AmbitoOperativo
    {
        $ambito = new AmbitoOperativo($request->attributes->get('membresiaValidada'));
        abort_unless($ambito->acceso(), 403);

        return $ambito;
    }

    private function contexto(Request $request, AmbitoOperativo $ambito): ContextoAuditoria
    {
        $area = $ambito->miembro->cargo?->departamento;

        return ContextoAuditoria::web($request, $ambito->empresa(), $area?->planta?->sede_id, $area?->id);
    }
}
