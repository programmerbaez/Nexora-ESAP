<?php

namespace App\Core\Auditoria;

use App\Core\Empresas\Modelos\Empresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class AuditoriaController
{
    public function __construct(private readonly RegistroAuditoria $registro) {}

    public function index(Request $request)
    {
        $empresa = $this->autorizar($request);
        $filtros = $this->filtros($request);
        $this->registro->registrar($this->contexto($request, $empresa), 'auditoria', AccionAuditoria::Acceso, 'libro', $empresa->id, 'consulta');

        $eventos = $this->consultar($empresa, $filtros)->orderByDesc('secuencia')->cursorPaginate(25)->withQueryString()
            ->through(fn ($evento) => $this->presentar($evento));

        return Inertia::render('auditoria/index', [
            'empresa' => $empresa->only('id', 'nombre', 'zona_horaria'),
            'eventos' => $eventos,
            'filtros' => $filtros,
            'acciones' => array_column(AccionAuditoria::cases(), 'value'),
            'departamentos' => $empresa->departamentos()->orderBy('nombre')->get(['id', 'nombre']),
            'usuarios' => $empresa->membresias()->with('usuario:id,name')->get(['id', 'user_id'])
                ->map(fn ($vinculo) => $vinculo->usuario?->only('id', 'name'))->filter()->values(),
            'dias' => $this->registro->dias($empresa->id),
        ]);
    }

    public function exportar(Request $request)
    {
        $empresa = $this->autorizar($request);
        $consulta = $this->consultar($empresa, $this->filtros($request));
        $limite = (int) $consulta->max('secuencia');
        $consulta->where('secuencia', '<=', $limite);
        if ($consulta->count() > 10000) {
            return back()->withErrors(['exportacion' => 'Reduce los filtros para exportar hasta 10.000 eventos.']);
        }

        $this->registro->registrar($this->contexto($request, $empresa), 'auditoria', AccionAuditoria::Exportacion, 'libro', $empresa->id, 'solicitud');

        return response()->streamDownload(function () use ($consulta) {
            $archivo = fopen('php://output', 'wb');
            try {
                fputcsv($archivo, [
                    'Secuencia', 'Empresa', 'Fecha UTC', 'Usuario', 'Sede', 'Departamento', 'Módulo', 'Acción', 'Entidad',
                    'Recurso', 'Motivo', 'Correlación', 'Resultado', 'Datos permitidos', 'Huella previa', 'Huella',
                ], ',', '"', '');
                foreach ($consulta->orderBy('secuencia')->cursor() as $evento) {
                    fputcsv($archivo, [
                        $evento->secuencia, $evento->empresa_id, $evento->fecha_hora, $evento->usuario_id, $evento->sede_id,
                        $evento->departamento_id, $evento->modulo, $evento->accion, $evento->entidad, $evento->recurso_id,
                        $evento->motivo, $evento->correlacion, $evento->resultado, $evento->datos, $evento->huella_previa, $evento->huella,
                    ], ',', '"', '');
                }
            } finally {
                fclose($archivo);
            }
        }, 'auditoria-empresa.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function retencion(Request $request)
    {
        $empresa = $this->autorizar($request);
        $datos = $request->validate(['dias' => ['required', 'integer', 'between:30,3650']]);
        DB::transaction(function () use ($request, $empresa, $datos) {
            Empresa::query()->whereKey($empresa->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('auditar', $empresa);
            $this->registro->cambiarRetencion($this->contexto($request, $empresa), (int) $datos['dias']);
        });

        return back()->with('status', 'Plazo de retención actualizado para los eventos nuevos.');
    }

    public function integridad(Request $request)
    {
        $empresa = $this->autorizar($request);
        $valida = $this->registro->verificar($empresa->id);

        return response()->json(['integra' => $valida], $valida ? 200 : 409);
    }

    private function filtros(Request $request): array
    {
        return $request->validate([
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'departamento_id' => ['nullable', 'integer', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
            'entidad' => ['nullable', 'regex:/^[a-z][a-z0-9-]{0,39}$/'],
            'recurso_id' => ['nullable', 'regex:/^(?:[1-9][0-9]{0,18}|[a-fA-F0-9-]{36})$/D'],
            'accion' => ['nullable', Rule::enum(AccionAuditoria::class)],
        ]);
    }

    private function consultar(Empresa $empresa, array $filtros): Builder
    {
        $consulta = $this->registro->eventos($empresa->id);
        foreach (['usuario_id', 'departamento_id', 'entidad', 'recurso_id', 'accion'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $consulta->where('fecha_hora', '>=', CarbonImmutable::parse($filtros['desde'], $empresa->zona_horaria)
                ->utc()->format('Y-m-d H:i:s.u'));
        }
        if (isset($filtros['hasta'])) {
            $consulta->where('fecha_hora', '<', CarbonImmutable::parse($filtros['hasta'], $empresa->zona_horaria)
                ->addDay()->utc()->format('Y-m-d H:i:s.u'));
        }

        return $consulta;
    }

    private function autorizar(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresaValidada');
        if ($request->user()->cannot('auditar', $empresa)) {
            $this->registro->registrar($this->contexto($request, $empresa), 'auditoria', AccionAuditoria::Acceso,
                'libro', $empresa->id, 'consulta', resultado: ResultadoAuditoria::Denegado);
        }
        Gate::authorize('auditar', $empresa);

        return $empresa;
    }

    private function contexto(Request $request, Empresa $empresa): ContextoAuditoria
    {
        $departamento = $request->attributes->get('membresiaValidada')->cargo?->departamento;

        return ContextoAuditoria::web($request, $empresa->id, $departamento?->planta?->sede_id, $departamento?->id);
    }

    private function presentar(object $evento): array
    {
        return [...(array) $evento, 'datos' => json_decode($evento->datos, true, flags: JSON_THROW_ON_ERROR)];
    }
}
