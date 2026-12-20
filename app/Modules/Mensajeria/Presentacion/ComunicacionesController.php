<?php

namespace App\Modules\Mensajeria\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Aprobaciones\Aplicacion\AprobacionesInternas;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Mensajeria\Aplicacion\AmbitoComunicaciones;
use App\Modules\Mensajeria\Aplicacion\AnunciosInternos;
use App\Modules\Mensajeria\Aplicacion\MensajeriaInterna;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class ComunicacionesController
{
    public function __construct(
        private readonly MensajeriaInterna $mensajes,
        private readonly AnunciosInternos $anuncios,
        private readonly NotificacionesInternas $notificaciones,
        private readonly AprobacionesInternas $aprobaciones,
    ) {}

    public function index(Request $request)
    {
        $ambito = $this->ambito($request);

        $acceso = new AccesoDocumental($ambito->miembro);
        $documentos = $acceso->consulta()->whereNotNull('blob_id')->whereNull('eliminado_en')->orderBy('nombre')->cursor()
            ->filter(fn ($nodo) => $acceso->nivel($nodo) !== null)->take(150)->map(fn ($nodo) => ['id' => $nodo->id, 'nombre' => $nodo->nombre])->values()->all();

        return Inertia::render('comunicaciones/index', [
            'reverb' => config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key') ? [
                'key' => config('broadcasting.connections.reverb.key'),
                'host' => config('broadcasting.connections.reverb.options.host'),
                'port' => (int) config('broadcasting.connections.reverb.options.port'),
                'tls' => config('broadcasting.connections.reverb.options.useTLS'),
            ] : null,
            'empresa' => $ambito->miembro->empresa->only('id', 'nombre'),
            'usuario' => $ambito->usuario(), 'administrador' => $ambito->admin(), 'documentos' => $documentos,
            'personas' => $ambito->personas()->map(fn ($persona) => ['id' => $persona->user_id, 'nombre' => $persona->usuario->name, 'aprueba' => AprobacionesInternas::puedeAprobar($persona)])->values(),
            'sedes' => $ambito->admin() ? $ambito->miembro->empresa->sedes()->get(['id', 'nombre']) : [],
            'departamentos' => $ambito->admin() ? $ambito->miembro->empresa->departamentos()->get(['id', 'nombre']) : [],
        ]);
    }

    public function datos(Request $request)
    {
        $ambito = $this->ambito($request);
        $filtros = $request->validate(['tipo' => ['nullable', Rule::in(NotificacionesInternas::TIPOS)], 'pendientes' => ['nullable', 'boolean'], 'antes' => ['nullable', 'integer', 'min:1']]);
        $this->notificaciones->procesar($ambito->empresa());

        return response()->json([
            'conversaciones' => $this->mensajes->conversaciones($ambito), 'anuncios' => $this->anuncios->listar($ambito),
            'notificaciones' => $this->notificaciones->listar($ambito, $filtros['tipo'] ?? null, (bool) ($filtros['pendientes'] ?? false), isset($filtros['antes']) ? (int) $filtros['antes'] : null),
            'silenciados' => json_decode($ambito->tabla('com_preferencias')->where('user_id', $ambito->usuario())->value('silenciados') ?? '[]', true),
            ...$this->aprobaciones->listar($ambito),
        ]);
    }

    public function crear(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', 'in:directa,canal'], 'titulo' => ['required_if:tipo,canal', 'nullable', 'string', 'max:160'],
            'destinatario' => ['required_if:tipo,directa', 'nullable', 'integer', 'min:1'], ...$this->reglasAmbito(),
        ]);

        return response()->json(['id' => $this->mensajes->crear($this->ambito($request), $this->contexto($request), $datos)], 201);
    }

    public function historial(Request $request, int $empresa, int $conversacion)
    {
        $datos = $request->validate(['antes' => ['nullable', 'integer', 'min:1', 'prohibits:despues'], 'despues' => ['nullable', 'integer', 'min:0']]);

        return response()->json($this->mensajes->mensajes($this->ambito($request), $conversacion, isset($datos['antes']) ? (int) $datos['antes'] : null, isset($datos['despues']) ? (int) $datos['despues'] : null));
    }

    public function enviar(Request $request, int $empresa, int $conversacion)
    {
        $datos = $request->validate([
            'clave' => ['required', 'uuid'], 'texto' => ['nullable', 'string', 'max:8000', 'required_without:documento_id'],
            'documento_id' => ['nullable', 'uuid'], 'menciones' => ['nullable', 'array', 'list', 'max:50'],
            'menciones.*' => ['integer', 'min:1', 'distinct'],
        ]);

        return response()->json(['id' => $this->mensajes->enviar($this->ambito($request), $this->contexto($request), $conversacion, $datos)], 201);
    }

    public function leerConversacion(Request $request, int $empresa, int $conversacion)
    {
        $datos = $request->validate(['mensaje_id' => ['required', 'integer', 'min:1']]);
        $this->mensajes->leer($this->ambito($request), $conversacion, (int) $datos['mensaje_id']);

        return response()->noContent();
    }

    public function publicar(Request $request)
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:160'], 'texto' => ['required', 'string', 'max:8000'],
            'prioridad' => ['required', 'in:normal,alta,urgente'], 'confirmar' => ['required', 'boolean'], ...$this->reglasAmbito(),
        ]);

        return response()->json(['id' => $this->anuncios->publicar($this->ambito($request), $this->contexto($request), $datos)], 201);
    }

    public function leerAnuncio(Request $request, int $empresa, int $id)
    {
        $this->anuncios->leer($this->ambito($request), $this->contexto($request), $id);

        return response()->noContent();
    }

    public function leerNotificacion(Request $request, int $empresa, int $id)
    {
        $this->notificaciones->leer($this->ambito($request), $id);

        return response()->noContent();
    }

    public function preferencias(Request $request)
    {
        $datos = $request->validate(['silenciados' => ['present', 'array', 'list', 'max:3'], 'silenciados.*' => ['distinct', 'in:mensaje,mencion,anuncio']]);
        $this->notificaciones->preferencias($this->ambito($request), $datos['silenciados']);

        return response()->noContent();
    }

    public function plantilla(Request $request)
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:120'], 'pasos' => ['required', 'array', 'list', 'min:1', 'max:10'], 'pasos.*' => ['integer', 'min:1', 'distinct']]);

        return response()->json(['id' => $this->aprobaciones->plantilla($this->ambito($request), $this->contexto($request), $datos)], 201);
    }

    public function solicitar(Request $request)
    {
        $datos = $request->validate(['plantilla_id' => ['required', 'integer', 'min:1'], 'titulo' => ['required', 'string', 'max:160'], 'dias' => ['required', 'integer', 'between:1,365'], 'documento_id' => ['nullable', 'uuid']]);

        return response()->json(['id' => $this->aprobaciones->solicitar($this->ambito($request), $this->contexto($request), $datos)], 201);
    }

    public function decidir(Request $request, int $empresa, int $id)
    {
        $datos = $request->validate(['paso' => ['required', 'integer', 'between:1,10'], 'decision' => ['required', 'in:aprobar,rechazar'], 'motivo' => ['required', 'string', 'max:1000']]);
        $this->aprobaciones->decidir($this->ambito($request), $this->contexto($request), $id, $datos);

        return response()->noContent();
    }

    private function reglasAmbito(): array
    {
        return ['sede_id' => ['nullable', 'integer', 'min:1'], 'departamento_id' => ['nullable', 'integer', 'min:1']];
    }

    private function ambito(Request $request): AmbitoComunicaciones
    {
        return new AmbitoComunicaciones($request->attributes->get('membresiaValidada'));
    }

    private function contexto(Request $request): ContextoAuditoria
    {
        $ambito = $this->ambito($request);
        $area = $ambito->miembro->cargo?->departamento;

        return ContextoAuditoria::web($request, $ambito->empresa(), $area?->planta?->sede_id, $area?->id);
    }
}
