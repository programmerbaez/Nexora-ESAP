<?php

namespace App\Modules\Produccion\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Produccion\Aplicacion\Produccion;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class ProduccionController
{
    public function __construct(private readonly Produccion $produccion) {}

    private function ambito(Request $r): AmbitoOperativo
    {
        $a = new AmbitoOperativo($r->attributes->get('membresiaValidada'));
        abort_unless($a->permite('produccion', 'consultar'), 403);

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

        return Inertia::render('produccion/index', ['empresa' => $a->miembro->empresa->only('id', 'nombre', 'zona_horaria'), 'permisos' => ['receta' => $a->miembro->rol === 'administrador', 'aprobar' => $a->permite('produccion', 'aprobar'), 'crear' => $a->permite('produccion', 'crear'), 'editar' => $a->permite('produccion', 'editar')]]);
    }

    public function datos(Request $r)
    {
        $a = $this->ambito($r);
        $ordenes = $this->produccion->ordenes($a)->orderByDesc('id')->limit(200)->get();
        $existencias = $a->tabla('inv_existencias')->whereIn('almacen_id', $a->almacenes()->select('id'))->get();

        return response()->json([
            'lineas' => $this->produccion->lineas($a)->get(),
            'departamentos' => $a->tabla('departamentos')->when($a->miembro->rol !== 'administrador', fn ($q) => $q->where('id', $a->miembro->cargo?->departamento_id))->get(['id', 'nombre']),
            'recetas' => $a->tabla('prod_recetas')->get(), 'ingredientes' => $a->tabla('prod_ingredientes')->get(),
            'articulos' => $a->tabla('adm_articulos')->get(), 'almacenes' => $a->almacenes()->get(),
            'existencias' => $existencias, 'lotes' => $a->tabla('inv_lotes')->whereIn('id', $existencias->pluck('lote_id'))->get(),
            'ordenes' => $ordenes, 'paradas' => $a->tabla('prod_paradas')->whereIn('orden_id', $ordenes->pluck('id'))->get(),
        ]);
    }

    public function linea(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['departamento_id' => 'required|integer|min:1', 'codigo' => 'required|string|max:40', 'nombre' => 'required|string|max:160']);

        return response()->json(['id' => $this->produccion->linea($a, $this->contexto($r, $a), $d)], 201);
    }

    public function receta(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['articulo_id' => 'required|integer|min:1', 'cantidad' => 'required|string|max:13', 'ingredientes' => 'required|array|min:1|max:100', 'ingredientes.*' => 'array:articulo_id,cantidad', 'ingredientes.*.articulo_id' => 'required|integer|min:1|distinct', 'ingredientes.*.cantidad' => 'required|string|max:13']);

        return response()->json(['id' => $this->produccion->receta($a, $this->contexto($r, $a), $d)], 201);
    }

    public function planificar(Request $r)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['clave' => 'required|uuid', 'receta_id' => 'required|integer|min:1', 'linea_id' => 'required|integer|min:1', 'almacen_id' => 'required|integer|min:1', 'colaborador_id' => 'nullable|integer|min:1', 'competencia_id' => 'nullable|integer|min:1', 'inicio' => 'required|date_format:Y-m-d\TH:i', 'fin' => 'required|date_format:Y-m-d\TH:i', 'cantidad' => 'required|string|max:13']);

        return response()->json(['id' => $this->produccion->planificar($a, $this->contexto($r, $a), $d)], 201);
    }

    public function iniciar(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $this->produccion->iniciar($a, $this->contexto($r, $a), $id);

        return response()->noContent();
    }

    public function parada(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['clave' => 'required|uuid', 'minutos' => 'required|integer|between:1,1440', 'motivo' => 'required|string|max:500']);

        return response()->json(['id' => $this->produccion->parada($a, $this->contexto($r, $a), $id, $d)], 201);
    }

    public function cerrar(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['clave' => 'required|uuid', 'lote' => 'required|string|max:80', 'vence_en' => 'nullable|date_format:Y-m-d', 'buena' => 'required|string|max:13', 'merma' => 'required|string|max:13', 'consumos' => 'required|array|min:1|max:200', 'consumos.*' => 'array:existencia_id,cantidad', 'consumos.*.existencia_id' => 'required|integer|min:1|distinct', 'consumos.*.cantidad' => 'required|string|max:13']);

        return response()->json(['lote_id' => $this->produccion->cerrar($a, $this->contexto($r, $a), $id, $d)]);
    }

    public function revertir(Request $r, int $empresa, int $id)
    {
        $a = $this->ambito($r);
        $d = $r->validate(['clave' => 'required|uuid', 'motivo' => 'required|string|max:500']);
        $this->produccion->revertir($a, $this->contexto($r, $a), $id, $d);

        return response()->noContent();
    }

    public function genealogia(Request $r, int $empresa, int $id)
    {
        return response()->json($this->produccion->genealogia($this->ambito($r), $id));
    }
}
