<?php

namespace App\Core\Dashboard;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\AlcanceOrganizacion;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\TalentoHumano\Aplicacion\AmbitoTalento;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class DashboardController
{
    public function __construct(private readonly ContextoEmpresa $contexto, private readonly WidgetsDashboard $widgets) {}

    public function index(Request $request)
    {
        $membresia = $this->contexto->activa($request);
        $alcance = $membresia ? new AlcanceOrganizacion($membresia) : null;
        $sedes = $alcance?->consulta('sedes')->orderBy('nombre')->get(['id', 'nombre']) ?? collect();
        $sede = $request->session()->get('dashboard.sede');
        $sedeId = is_int($sede) && $sedes->contains('id', $sede) ? $sede : null;
        $empresa = $membresia?->empresa;
        $permitidos = $alcance ? $this->widgets->disponibles($alcance) : [];

        return Inertia::render('dashboard', [
            'autenticado' => true,
            'empresas' => $request->user()->membresias()->activa()->with('empresa:id,nombre')->get(['empresa_id'])
                ->map(fn ($item) => $item->empresa->only('id', 'nombre'))->sortBy('nombre')->values(),
            'empresaActiva' => $empresa?->only('id', 'nombre', 'zona_horaria', 'es_demostracion'),
            'sedeActiva' => $sedeId,
            'sedes' => $sedes,
            'rol' => $membresia?->rol,
            'puedeIncorporar' => $request->user()->can('incorporar', Empresa::class),
            'cargo' => $membresia?->cargo?->nombre,
            'departamento' => $membresia?->cargo?->departamento?->nombre,
            'documentos' => $empresa ? route('empresas.documentos.explorar', $empresa->id, false) : null,
            'auditoria' => $empresa && $request->user()->can('auditar', $empresa) ? route('empresas.auditoria.index', $empresa->id, false) : null,
            'talento' => $membresia && (new AmbitoTalento($membresia))->acceso() ? route('empresas.talento-humano.index', $empresa->id, false) : null,
            'administracion' => $membresia && (new AmbitoOperativo($membresia))->acceso() ? route('empresas.administracion.index', $empresa->id, false) : null,
            'organizacion' => $empresa ? route('empresas.organizacion', $empresa->id, false) : null,
            'widgets' => $permitidos,
            'preferencias' => $membresia?->preferencias_dashboard,
            'contenido' => $alcance ? Inertia::defer(fn () => $this->widgets->datos($alcance, $sedeId, $permitidos)) : null,
        ])->withViewData('dashboardPrivado', true)->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function seleccionar(Request $request, RegistroAuditoria $auditoria)
    {
        $datos = $request->validate(['empresa_id' => ['required', 'integer', 'min:1'], 'sede_id' => ['nullable', 'integer', 'min:1']]);
        $membresia = $this->contexto->membresia($request->user(), (int) $datos['empresa_id']);
        abort_unless($membresia, 404);
        $alcance = new AlcanceOrganizacion($membresia);
        $sede = isset($datos['sede_id']) ? (int) $datos['sede_id'] : null;
        abort_if($sede !== null && ! $alcance->consulta('sedes')->whereKey($sede)->exists(), 404);
        $auditoria->registrar(ContextoAuditoria::web($request, $membresia->empresa_id, $sede, $alcance->departamentoId()),
            'dashboard', AccionAuditoria::Acceso, 'empresa', $membresia->empresa_id, 'consulta');
        $request->session()->put([ContextoEmpresa::SESION => $membresia->empresa_id, 'dashboard.sede' => $sede]);
        Inertia::clearHistory();

        return to_route('dashboard');
    }

    public function personalizar(Request $request)
    {
        $alcance = $this->exigirAlcance($request);
        $this->verificarEmpresa($request, $alcance);
        $claves = array_keys($this->widgets->disponibles($alcance));
        $preferencias = $request->validate([
            'orden' => ['present', 'array', 'list', 'max:9'],
            'orden.*' => ['string', 'distinct', Rule::in($claves)],
            'ocultos' => ['present', 'array', 'list', 'max:9'],
            'ocultos.*' => ['string', 'distinct', Rule::in($claves)],
        ]);
        $alcance->membresia->update(['preferencias_dashboard' => $preferencias]);

        return to_route('dashboard');
    }

    public function buscar(Request $request)
    {
        $alcance = $this->exigirAlcance($request);
        $this->verificarEmpresa($request, $alcance);
        $datos = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']]);
        $termino = str_replace(['%', '_', '\\'], '', trim($datos['q']));
        if (mb_strlen($termino) < 2) {
            return response()->json([]);
        }
        $sede = $request->session()->get('dashboard.sede');
        $sede = is_int($sede) && $alcance->consulta('sedes')->whereKey($sede)->exists() ? $sede : null;
        $destino = route('empresas.organizacion', $alcance->membresia->empresa_id, false);

        return response()->json(collect(config('empresas.catalogos'))->flatMap(function ($catalogo) use ($alcance, $sede, $termino, $destino) {
            return $alcance->consulta($catalogo['relacion'], $sede)
                ->where(fn ($consulta) => $consulta->whereLike('nombre', "%{$termino}%")->orWhereLike('codigo', "%{$termino}%"))
                ->orderBy('nombre')->limit(4)->get(['id', 'codigo', 'nombre'])
                ->map(fn ($fila) => ['titulo' => $fila->nombre, 'detalle' => $catalogo['etiqueta'].' · '.$fila->codigo, 'href' => $destino]);
        }))->header('Cache-Control', 'private, no-store');
    }

    private function verificarEmpresa(Request $request, AlcanceOrganizacion $alcance): void
    {
        $datos = $request->validate(['empresa_id' => ['required', 'integer', 'min:1']]);
        abort_unless((int) $datos['empresa_id'] === $alcance->membresia->empresa_id, 404);
    }

    private function exigirAlcance(Request $request): AlcanceOrganizacion
    {
        $membresia = $this->contexto->activa($request);
        abort_unless($membresia, 404);

        return new AlcanceOrganizacion($membresia);
    }
}
