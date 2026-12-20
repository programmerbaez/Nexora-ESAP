<?php

namespace App\Modules\TalentoHumano\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\TalentoHumano\Aplicacion\AmbitoTalento;
use App\Modules\TalentoHumano\Aplicacion\Disponibilidad;
use App\Modules\TalentoHumano\Aplicacion\Formacion;
use App\Modules\TalentoHumano\Aplicacion\Jornadas;
use App\Modules\TalentoHumano\Aplicacion\Personal;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class TalentoController
{
    public function __construct(private readonly Personal $personal, private readonly Jornadas $jornadas, private readonly Formacion $formacion, private readonly Disponibilidad $disponibilidad) {}

    public function index(Request $request)
    {
        $ambito = $this->ambito($request);

        return Inertia::render('talento-humano/index', [
            'empresa' => $ambito->miembro->empresa->only('id', 'nombre', 'zona_horaria'),
            'usuario' => $ambito->usuario(),
            'gestor' => $ambito->gestores(),
            'administrador' => $ambito->miembro->rol === 'administrador',
        ]);
    }

    public function datos(Request $request)
    {
        $ambito = $this->ambito($request);
        $personas = $ambito->colaboradores()->orderBy('nombre')->get();
        $ids = $personas->pluck('id');
        $acceso = new AccesoDocumental($ambito->miembro);
        $expedientes = $ambito->tabla('th_expedientes')->whereIn('colaborador_id', $ids)->get()->map(function ($fila) use ($acceso) {
            $nodo = $acceso->nodo($fila->documento_id);

            return $nodo && $acceso->nivel($nodo) ? ['id' => $fila->id, 'colaborador_id' => $fila->colaborador_id, 'nombre' => $nodo->nombre, 'href' => route('empresas.documentos.descargar', [$acceso->empresa(), $nodo->id], false)] : null;
        })->filter()->values();
        $cargos = $ambito->gestores() ? $ambito->cargos()->get(['id', 'nombre', 'departamento_id']) : $ambito->tabla('cargos')->whereIn('id', $personas->pluck('cargo_id'))->get(['id', 'nombre', 'departamento_id']);
        $cuentas = $ambito->gestores() ? $ambito->miembro->empresa->membresias()->activa()->whereIn('cargo_id', $cargos->pluck('id'))->with('usuario:id,name')->get(['user_id', 'cargo_id'])->map(fn ($m) => ['id' => $m->user_id, 'nombre' => $m->usuario?->name, 'cargo_id' => $m->cargo_id]) : [];

        return response()->json([
            'colaboradores' => $personas, 'cargos' => $cargos, 'cuentas' => $cuentas,
            'asignaciones' => $ambito->tabla('th_asignaciones')->whereIn('colaborador_id', $ids)->orderByDesc('id')->limit(300)->get(),
            'turnos' => $ambito->tabla('th_turnos')->whereIn('colaborador_id', $ids)->orderByDesc('inicio')->limit(300)->get(),
            'ausencias' => $ambito->tabla('th_ausencias')->whereIn('colaborador_id', $ids)->orderByDesc('id')->limit(300)->get()->map(function ($fila) {
                $fila->motivo_decision = $fila->motivo_decision ? decrypt($fila->motivo_decision) : null;

                return $fila;
            }),
            'competencias' => $ambito->tabla('th_competencias')->orderBy('nombre')->get(),
            'formaciones' => $ambito->tabla('th_formaciones')->whereIn('colaborador_id', $ids)->orderByDesc('id')->limit(300)->get(),
            'alertas' => $this->formacion->alertas($ambito), 'expedientes' => $expedientes,
            'documentos' => $ambito->gestores() ? $acceso->consulta()->whereNull('padre_id')->whereNotNull('blob_id')->whereNull('eliminado_en')->orderBy('nombre')->cursor()
                ->filter(fn ($nodo) => $acceso->nivel($nodo) === 'edicion' && $acceso->expediente($nodo->id) === null)->take(150)->map(fn ($nodo) => ['id' => $nodo->id, 'nombre' => $nodo->nombre])->values()->all() : [],
        ]);
    }

    public function guardar(Request $request, int $empresa, ?int $id = null)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:40'], 'nombre' => ['required', 'string', 'max:160'], 'cargo_id' => ['required', 'integer', 'min:1'], 'user_id' => ['nullable', 'integer', 'min:1'], 'alta_en' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['id' => $this->personal->guardar($ambito, $this->contexto($request, $ambito), $datos, $id)], $id === null ? 201 : 200);
    }

    public function baja(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $this->personal->baja($ambito, $this->contexto($request, $ambito), $id);

        return response()->noContent();
    }

    public function turno(Request $request)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['colaborador_id' => ['required', 'integer', 'min:1'], ...$this->periodo()]);

        return response()->json(['id' => $this->jornadas->turno($ambito, $this->contexto($request, $ambito), $datos)], 201);
    }

    public function cancelarTurno(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $this->jornadas->cancelarTurno($ambito, $this->contexto($request, $ambito), $id);

        return response()->noContent();
    }

    public function ausencia(Request $request)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['colaborador_id' => ['required', 'integer', 'min:1'], 'clave' => ['required', 'uuid'], ...$this->periodo()]);

        return response()->json(['id' => $this->jornadas->ausencia($ambito, $this->contexto($request, $ambito), $datos)], 201);
    }

    public function decidir(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['decision' => ['required', 'in:aprobar,rechazar'], 'motivo' => ['required', 'string', 'max:500']]);
        $this->jornadas->decidir($ambito, $this->contexto($request, $ambito), $id, $datos['decision'], $datos['motivo']);

        return response()->noContent();
    }

    public function competencia(Request $request, int $empresa, ?int $id = null)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:40'], 'nombre' => ['required', 'string', 'max:160'], 'activa' => ['required', 'boolean']]);

        return response()->json(['id' => $this->formacion->competencia($ambito, $this->contexto($request, $ambito), $datos, $id)], $id === null ? 201 : 200);
    }

    public function formar(Request $request)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['colaborador_id' => ['required', 'integer', 'min:1'], 'competencia_id' => ['required', 'integer', 'min:1'], 'obtenida_en' => ['required', 'date_format:Y-m-d'], 'vence_en' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['id' => $this->formacion->registrar($ambito, $this->contexto($request, $ambito), $datos)], 201);
    }

    public function revocarFormacion(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $this->formacion->revocar($ambito, $this->contexto($request, $ambito), $id);

        return response()->noContent();
    }

    public function expediente(Request $request, int $empresa, int $id)
    {
        $ambito = $this->ambito($request);
        $datos = $request->validate(['documento_id' => ['required', 'uuid']]);

        return response()->json(['id' => $this->personal->expediente($ambito, $this->contexto($request, $ambito), $id, $datos['documento_id'])], 201);
    }

    public function disponibilidad(Request $request)
    {
        $ambito = new AmbitoTalento($request->attributes->get('membresiaValidada'));
        $datos = $request->validate(['modulo' => ['required', 'in:produccion,mantenimiento,sst'], 'departamento_id' => ['required', 'integer', 'min:1'], 'competencia_id' => ['nullable', 'integer', 'min:1'], ...$this->periodo()]);

        return response()->json($this->disponibilidad->consultar($ambito, $datos['modulo'], (int) $datos['departamento_id'], $datos['inicio'], $datos['fin'], isset($datos['competencia_id']) ? (int) $datos['competencia_id'] : null));
    }

    private function periodo(): array
    {
        return ['inicio' => ['required', 'date_format:Y-m-d\TH:i'], 'fin' => ['required', 'date_format:Y-m-d\TH:i']];
    }

    private function ambito(Request $request): AmbitoTalento
    {
        $ambito = new AmbitoTalento($request->attributes->get('membresiaValidada'));
        abort_unless($ambito->acceso(), 403);

        return $ambito;
    }

    private function contexto(Request $request, AmbitoTalento $ambito): ContextoAuditoria
    {
        $area = $ambito->miembro->cargo?->departamento;

        return ContextoAuditoria::web($request, $ambito->empresa(), $area?->planta?->sede_id, $area?->id);
    }
}
