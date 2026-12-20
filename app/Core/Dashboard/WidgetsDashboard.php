<?php

namespace App\Core\Dashboard;

use App\Core\Empresas\Aplicacion\AlcanceOrganizacion;
use App\Core\Empresas\Aplicacion\PermisosModulo;
use App\Modules\Aprobaciones\Aplicacion\AprobacionesInternas;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\HistorialDocumental;
use App\Modules\Mensajeria\Aplicacion\AmbitoComunicaciones;
use App\Modules\Mensajeria\Aplicacion\AnunciosInternos;
use App\Modules\Mensajeria\Aplicacion\MensajeriaInterna;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use App\Modules\TalentoHumano\Aplicacion\AmbitoTalento;
use App\Modules\TalentoHumano\Aplicacion\Formacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class WidgetsDashboard
{
    private const TITULOS = [
        'indicadores' => 'Indicadores empresariales', 'tareas' => 'Tareas pendientes',
        'aprobaciones' => 'Solicitudes por aprobar', 'actividad' => 'Actividad reciente',
        'calendario' => 'Calendario', 'comunicados' => 'Comunicados internos',
        'documentos' => 'Documentos recientes', 'modulos' => 'Accesos a módulos',
        'alertas' => 'Alertas operativas',
    ];

    public function disponibles(AlcanceOrganizacion $alcance): array
    {
        $administrador = $alcance->administrador();
        $cargo = $alcance->membresia->cargo;
        $permitidos = ['indicadores', 'actividad', 'comunicados', 'modulos'];
        if ($administrador || $cargo) {
            array_push($permitidos, 'tareas', 'calendario', 'documentos', 'alertas');
        }
        if ($administrador || $cargo?->dashboard_aprueba) {
            $permitidos[] = 'aprobaciones';
        }

        return array_intersect_key(self::TITULOS, array_flip($permitidos));
    }

    public function datos(AlcanceOrganizacion $alcance, ?int $sede, array $permitidos): array
    {
        $empresa = $alcance->membresia->empresa;
        $permisos = new PermisosModulo($alcance->membresia);
        $usaAlertas = isset($permitidos['alertas']);
        $exportaciones = $this->exportaciones($alcance)->whereIn('estado', ['lista', 'fallida', 'rechazada'])
            ->latest()->limit(8)->get(['estado', 'created_at']);
        $estados = [
            'lista' => ['Exportación disponible', 'Puedes descargarla desde la organización.'],
            'fallida' => ['Exportación fallida', 'La solicitud de CSV no pudo completarse.'],
            'rechazada' => ['Exportación rechazada', 'La solicitud no tenía acceso vigente al procesarse.'],
        ];
        $eventos = $exportaciones->map(fn ($fila) => [
            'titulo' => $estados[$fila->estado][0], 'detalle' => $estados[$fila->estado][1],
            'fecha' => $fila->created_at->toISOString(), 'estado' => $fila->estado,
        ]);
        // Las exportaciones son de ámbito empresarial. No se atribuyen a una sede.
        $datos = [
            'indicadores' => collect(['sedes' => 'Sedes visibles', 'plantas' => 'Plantas visibles', 'departamentos' => 'Departamentos visibles'])
                ->map(fn ($etiqueta, $relacion) => ['titulo' => $etiqueta, 'valor' => $alcance->consulta($relacion, $sede)->count()])->values(),
            'modulos' => $empresa->modulos()->orderBy('clave')->pluck('clave')->filter(fn ($clave) => $permisos->permite($clave, 'consultar', $alcance->departamentoId()))->values()->map(fn ($clave) => [
                'titulo' => config("empresas.modulos.{$clave}", $clave),
                'href' => $clave === 'calidad' ? route('empresas.calidad.index', $empresa->id, false) : ($clave === 'produccion' ? route('empresas.produccion.index', $empresa->id, false) : ($clave === 'talento-humano' ? route('empresas.talento-humano.index', $empresa->id, false) : (in_array($clave, ['administracion', 'compras', 'inventarios'], true) ? route('empresas.administracion.index', $empresa->id, false) : null))),
                'detalle' => $clave === 'calidad' ? 'Inspecciones, liberación y CAPA.' : ($clave === 'talento-humano' ? 'Personal, turnos y formación según permisos.' : (in_array($clave, ['administracion', 'compras', 'inventarios'], true) ? 'Catálogos, solicitudes y existencias según permisos.' : 'Módulo operativo en desarrollo.')),
            ]),
            'actividad' => $sede === null ? $eventos : [],
            'notificaciones' => $eventos,
            'mensajes' => [],
        ];

        if (isset($permitidos['documentos'])) {
            $acceso = new AccesoDocumental($alcance->membresia);
            $href = route('empresas.documentos.explorar', ['empresa' => $empresa->id, 'vista' => 'recientes'], false);
            $datos['documentos'] = $acceso->recientes()->cursor()->filter(fn ($nodo) => $acceso->nivel($nodo) !== null)
                ->take(5)->map(fn ($nodo) => [
                    'titulo' => $nodo->nombre, 'fecha' => Carbon::parse($nodo->accedido_en)->toISOString(), 'href' => $href,
                ])->values()->all();
        }

        if ($usaAlertas) {
            $datos['alertas'] = $sede === null ? $eventos->whereIn('estado', ['fallida', 'rechazada'])->values() : [];
        }

        if ($empresa->es_demostracion) {
            $tipos = array_merge(array_keys($permitidos), ['notificaciones', 'mensajes']);
            $registro = $this->eventosDemo($alcance, $sede)->whereIn('tipo', $tipos)
                ->orderBy('fecha')->orderBy('id')->get(['tipo', 'titulo', 'detalle', 'fecha'])->groupBy('tipo');
            foreach ($registro as $tipo => $filas) {
                if ($tipo === 'documentos' && ! empty($datos['documentos'])) {
                    continue;
                }
                $datos[$tipo] = $filas->map(fn ($fila) => [
                    'titulo' => $fila->titulo, 'detalle' => $fila->detalle, 'fecha' => $fila->fecha, 'ficticio' => true,
                ])->values();
            }
        }

        if ($sede === null) {
            $ambito = new AmbitoComunicaciones($alcance->membresia);
            $base = '/empresas/'.$empresa->id.'/comunicaciones';
            $mensajes = collect(app(MensajeriaInterna::class)->conversaciones($ambito))->filter(fn ($fila) => $fila['no_leidos'] > 0)
                ->take(8)->map(fn ($fila) => ['titulo' => $fila['titulo'], 'detalle' => $fila['no_leidos'].' sin leer', 'href' => $base.'?conversacion='.$fila['id']]);
            $comunicados = collect(app(AnunciosInternos::class)->listar($ambito))->take(5)
                ->map(fn ($fila) => ['titulo' => $fila['titulo'], 'detalle' => $fila['prioridad'], 'href' => $base.'?seccion=anuncios']);
            $notificaciones = collect(app(NotificacionesInternas::class)->listar($ambito, pendientes: true))->take(8);
            $datos['mensajes'] = $mensajes->concat($datos['mensajes'])->values();
            $datos['comunicados'] = $comunicados->concat($datos['comunicados'] ?? [])->values();
            $datos['notificaciones'] = $notificaciones->concat($datos['notificaciones'])->values();
            if (isset($permitidos['aprobaciones'])) {
                $aprobaciones = collect(app(AprobacionesInternas::class)->listar($ambito)['solicitudes'])->filter(fn ($fila) => $fila['puede_decidir'])
                    ->take(5)->map(fn ($fila) => ['titulo' => $fila['titulo'], 'detalle' => 'Paso '.$fila['paso'], 'href' => $base.'?seccion=aprobaciones']);
                $datos['aprobaciones'] = $aprobaciones->concat($datos['aprobaciones'] ?? [])->values();
            }
        }

        $talento = new AmbitoTalento($alcance->membresia);
        if ($sede === null && $talento->acceso()) {
            $total = count(app(Formacion::class)->alertas($talento));
            $datos['indicadores'] = collect($datos['indicadores'])->push(['titulo' => 'Vigencias de formación por revisar', 'valor' => $total])->values();
            if ($total > 0 && $usaAlertas) {
                $datos['alertas'] = collect($datos['alertas'] ?? [])->push(['titulo' => 'Formación por revisar', 'detalle' => $total.' vigencias en tu alcance', 'href' => route('empresas.talento-humano.index', $empresa->id, false)])->values();
            }
        }

        $avisos = HistorialDocumental::avisos($acceso ?? new AccesoDocumental($alcance->membresia));
        $datos['notificaciones'] = collect($avisos)->take(8)->map(fn ($aviso) => [
            'titulo' => $aviso['nombre'], 'detalle' => $aviso['mensaje'], 'fecha' => $aviso['fecha'],
            'href' => route('empresas.documentos.explorar', ['empresa' => $empresa->id], false),
        ])->concat($datos['notificaciones']);

        return $datos;
    }

    private function exportaciones(AlcanceOrganizacion $alcance)
    {
        return $alcance->membresia->empresa->exportaciones()->where('user_id', $alcance->membresia->user_id)
            ->when(! $alcance->administrador(), fn ($consulta) => $consulta->where(fn ($filtro) => $filtro
                ->where('estado', '!=', 'lista')->orWhere('alcance_datos', $alcance->firmaExportacion())));
    }

    private function eventosDemo(AlcanceOrganizacion $alcance, ?int $sede): Builder
    {
        $consulta = DB::table('eventos_dashboard_demo')->where('empresa_id', $alcance->membresia->empresa_id);

        if (! $alcance->administrador()) {
            $consulta->where(fn (Builder $filtro) => $filtro->whereNull('departamento_id')
                ->when($alcance->departamentoId(), fn (Builder $filtro, int $id) => $filtro->orWhere('departamento_id', $id)));
        }
        if ($sede !== null) {
            $consulta->where(fn (Builder $filtro) => $filtro->whereNull('departamento_id')
                ->orWhereIn('departamento_id', $alcance->consulta('departamentos', $sede)->select('id')));
        }

        return $consulta;
    }
}
