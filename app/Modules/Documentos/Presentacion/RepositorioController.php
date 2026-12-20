<?php

namespace App\Modules\Documentos\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\HistorialDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class RepositorioController
{
    public function __construct(private readonly RepositorioDocumental $repositorio) {}

    public function explorar(Request $request)
    {
        $acceso = $this->acceso($request);
        $filtros = $request->validate([
            'carpeta' => ['nullable', 'uuid'], 'vista' => ['nullable', 'in:explorar,favoritos,recientes,compartidos,papelera,buscar'],
            'q' => ['nullable', 'string', 'max:100'], 'pagina' => ['nullable', 'integer', 'between:1,10000'],
        ]);
        $vista = $filtros['vista'] ?? 'explorar';
        $carpeta = $vista === 'explorar' ? $acceso->carpeta($filtros['carpeta'] ?? null) : null;
        $pagina = (int) ($filtros['pagina'] ?? 1);
        $persona = DB::table('documentos_personales')->where(['empresa_id' => $acceso->empresa(), 'user_id' => $acceso->usuario()]);
        $consulta = $vista === 'recientes' ? $acceso->recientes() : $acceso->consulta();
        match ($vista) {
            'explorar' => $consulta->where('padre_id', $carpeta?->id)->whereNull('eliminado_en'),
            'favoritos' => $consulta->whereIn('id', (clone $persona)->where('favorito', true)->select('nodo_id'))->whereNull('eliminado_en'),
            'recientes' => $consulta,
            'compartidos' => $consulta->whereIn('id', DB::table('documentos_permisos')->where('empresa_id', $acceso->empresa())
                ->when(! $acceso->administrador(), fn ($filtro) => $filtro->where('user_id', $acceso->usuario()))
                ->whereIn('nivel', ['lectura', 'edicion'])->select('nodo_id'))->whereNull('eliminado_en'),
            'papelera' => $consulta->whereNotNull('eliminado_en')->orderByDesc('eliminado_en'),
            'buscar' => $this->filtrarBusqueda($consulta, (string) ($filtros['q'] ?? '')),
        };

        $filas = [];
        $saltadas = 0;
        foreach ($consulta->orderBy('nombre_clave')->orderBy('id')->cursor() as $nodo) {
            $acceso->recordar($nodo);
            $nivel = $acceso->nivel($nodo, $vista === 'papelera');
            if ($nivel === null || ($vista === 'papelera' && $nivel !== 'edicion') || $saltadas++ < ($pagina - 1) * 45) {
                continue;
            }
            $filas[] = [$nodo, $nivel];
            if (count($filas) === 46) {
                break;
            }
        }
        $siguiente = count($filas) > 45;
        $filas = array_slice($filas, 0, 45);
        $favoritos = (clone $persona)->whereIn('nodo_id', array_map(fn ($fila) => $fila[0]->id, $filas))->where('favorito', true)->pluck('nodo_id')->all();
        $blobIds = array_unique(array_filter(array_map(fn ($fila) => $fila[0]->blob_id, $filas)));
        $blobs = $this->repositorio->blobs($acceso->empresa())->whereIn('id', $blobIds)->get(['id', 'bytes', 'mime', 'estado'])->keyBy('id');

        $propiedades = array_map(function (array $fila) use ($blobs, $favoritos) {
            [$nodo, $nivel] = $fila;
            $blob = $blobs->get($nodo->blob_id);

            return [
                'id' => $nodo->id, 'nombre' => $nodo->nombre, 'carpeta' => $nodo->blob_id === null,
                'version' => $nodo->version, 'estadoDocumental' => json_decode($nodo->control ?? '{}')->estado ?? null,
                'descripcion' => $nodo->descripcion, 'etiquetas' => json_decode($nodo->etiquetas ?? '[]', true),
                'editables' => $nivel === 'edicion', 'favorito' => in_array($nodo->id, $favoritos, true),
                'bytes' => $blob ? (int) $blob->bytes : null, 'estado' => $blob?->estado, 'modificado' => $nodo->updated_at,
                'previa' => $blob?->estado === 'limpio' && in_array($blob->mime, config('documentos.vista_previa'), true),
                'previaImagen' => $blob && str_starts_with($blob->mime, 'image/'),
            ];
        }, $filas);

        $empresa = $acceso->membresia->empresa;
        $relaciones = $acceso->administrador() ? DB::table('documentos_permisos')->where('empresa_id', $empresa->id)
            ->whereIn('nodo_id', array_column($propiedades, 'id'))->get(['nodo_id', 'user_id', 'nivel'])->groupBy('nodo_id')->all() : [];
        $ruta = $carpeta ? array_values(array_map(fn ($nodo) => ['id' => $nodo->id, 'nombre' => $nodo->nombre],
            array_filter(array_reverse($acceso->ascendencia($carpeta)), fn ($nodo) => $acceso->nivel($nodo) !== null))) : [];

        return Inertia::render('documentos/explorador', [
            'empresa' => $empresa->only('id', 'nombre'),
            'vista' => $vista, 'consulta' => $filtros['q'] ?? '', 'pagina' => $pagina, 'siguiente' => $siguiente,
            'carpeta' => $carpeta?->id, 'ruta' => $ruta, 'filas' => $propiedades,
            'avisos' => HistorialDocumental::avisos($acceso),
            'puedeCrear' => $vista === 'explorar' && ($carpeta ? $acceso->nivel($carpeta) === 'edicion' : $acceso->administrador()),
            'administrador' => $acceso->administrador(),
            'permisos' => (object) $relaciones,
            'integrantes' => $acceso->administrador() ? $empresa->membresias()->activa()->where('rol', 'integrante')->with('usuario:id,name,email_verified_at')
                ->get(['id', 'user_id'])->filter(fn ($membresia) => $membresia->usuario?->hasVerifiedEmail())
                ->map(fn ($membresia) => $membresia->usuario->only('id', 'name'))->values() : [],
            'cuota' => $this->repositorio->limite($empresa->id),
            'ocupado' => $this->repositorio->ocupado($empresa->id),
            'maximoKb' => $this->limiteCarga(),
            'maximoLote' => $this->limitePeticion(),
            'archivosPorLote' => max(1, min(20, (int) ini_get('max_file_uploads'))),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function carpeta(Request $request)
    {
        $datos = $request->validate(['padre' => ['nullable', 'uuid'], 'nombre' => ['required', 'string', 'max:180']]);
        $this->repositorio->carpeta($this->acceso($request), $this->contexto($request), $datos['padre'] ?? null, $datos['nombre']);

        return back()->with('status', 'Carpeta creada.');
    }

    public function cargar(Request $request)
    {
        $datos = $request->validate([
            'padre' => ['nullable', 'uuid'], 'archivos' => ['nullable', 'array', 'list', 'max:20'],
            'archivos.*' => ['required', 'file', 'max:'.$this->limiteCarga()],
            'rutas' => ['nullable', 'array', 'max:20'], 'rutas.*' => ['required', 'string', 'max:4096'],
            'cantidad' => ['nullable', 'integer', 'between:1,20'],
            'directorios' => ['nullable', 'array', 'list', 'max:300'], 'directorios.*' => ['required', 'string', 'max:4096'],
        ]);
        if (isset($datos['cantidad']) && count($datos['archivos'] ?? []) !== (int) $datos['cantidad']) {
            throw ValidationException::withMessages(['archivos' => 'El servidor no recibió todos los archivos del lote.']);
        }
        if (empty($datos['archivos']) && empty($datos['directorios'])) {
            throw ValidationException::withMessages(['archivos' => 'Selecciona archivos o carpetas para importar.']);
        }
        $this->repositorio->cargar($this->acceso($request), $this->contexto($request), $datos['padre'] ?? null,
            $datos['archivos'] ?? [], $datos['rutas'] ?? [], $datos['directorios'] ?? []);

        return back()->with('status', 'Carga guardada.');
    }

    public function historial(Request $request, int $empresa, string $nodo)
    {
        return response()->json(HistorialDocumental::listar($this->acceso($request), $nodo))->header('Cache-Control', 'private, no-store');
    }

    public function texto(Request $request, int $empresa, string $nodo, int $numero)
    {
        $texto = $this->repositorio->texto($this->acceso($request), $this->contexto($request), $nodo, $numero);

        return response()->json(compact('texto'))->header('Cache-Control', 'private, no-store');
    }

    public function versionar(Request $request, int $empresa, string $nodo)
    {
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'cambio' => ['required', 'string', 'max:1000'],
            'archivo' => ['required_without_all:control,restaurar,revisado', 'file', 'max:'.$this->limiteCarga()],
            'revisado' => ['sometimes', 'accepted', 'prohibits:archivo,control,restaurar'],
            'restaurar' => ['integer', 'min:1', 'prohibits:archivo,control'],
            'control' => ['array:estado,codigo,desde,hasta,responsable,aprobadores,revision,periodo,referencias'],
            'control.estado' => ['required_with:control', 'string', Rule::in(config('documentos.estados'))],
            'control.codigo' => ['nullable', 'string', 'max:100'],
            'control.desde' => ['nullable', 'date_format:Y-m-d'],
            'control.hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('control.desde'), 'after_or_equal:control.desde')],
            'control.responsable' => ['nullable', 'integer', 'min:1'],
            'control.aprobadores' => ['array', 'list', 'max:100'],
            'control.aprobadores.*' => ['integer', 'distinct', 'min:1'],
            'control.revision' => ['nullable', 'date_format:Y-m-d'],
            'control.periodo' => ['nullable', 'integer', 'between:1,36500'],
            'control.referencias' => ['array', 'list', 'max:100'],
            'control.referencias.*' => ['required', 'string', 'distinct', 'max:255'],
        ]);
        $this->repositorio->versionar($this->acceso($request), $this->contexto($request), $nodo, $datos);

        return back()->with('status', 'Versión registrada.');
    }

    public function actualizar(Request $request, int $empresa, string $nodo)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:180'], 'descripcion' => ['nullable', 'string', 'max:1000'],
            'version' => ['integer', 'min:0'],
            'etiquetas' => ['nullable', 'array', 'list', 'max:12'],
            'etiquetas.*' => ['required', 'string', 'distinct:ignore_case', 'max:40'],
        ]);
        $this->repositorio->actualizar($this->acceso($request), $this->contexto($request), $nodo, $datos);

        return back()->with('status', 'Metadatos guardados.');
    }

    public function trasladar(Request $request, int $empresa, string $nodo)
    {
        $datos = $request->validate([
            'destino' => ['nullable', 'uuid'], 'nombre' => ['required', 'string', 'max:180'], 'copiar' => ['required', 'boolean'],
            'version' => ['integer', 'min:0'],
        ]);
        $copiar = (bool) $datos['copiar'];
        $this->repositorio->moverOCopiar($this->acceso($request), $this->contexto($request), $nodo, $datos['destino'] ?? null, $datos['nombre'], $copiar, $datos['version'] ?? null);

        return back()->with('status', $copiar ? 'Copia creada.' : 'Elemento movido.');
    }

    public function papelera(Request $request, int $empresa, string $nodo)
    {
        $restaurar = $request->routeIs('empresas.documentos.restaurar');
        $this->repositorio->papelera($this->acceso($request), $this->contexto($request), $nodo, $restaurar);

        return back()->with('status', $restaurar ? 'Elemento restaurado.' : 'Elemento enviado a la papelera.');
    }

    public function purgar(Request $request, int $empresa, string $nodo)
    {
        $this->repositorio->purgar($this->acceso($request), $this->contexto($request), $nodo);

        return back()->with('status', 'Elemento eliminado definitivamente.');
    }

    public function permiso(Request $request, int $empresa, string $nodo)
    {
        $datos = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'nivel' => ['nullable', 'in:lectura,edicion,ninguno']]);
        $this->repositorio->compartir($this->acceso($request), $this->contexto($request), $nodo, (int) $datos['user_id'], $datos['nivel'] ?? null);

        return back()->with('status', 'Permiso actualizado.');
    }

    public function favorito(Request $request, int $empresa, string $nodo)
    {
        $datos = $request->validate(['favorito' => ['required', 'boolean']]);
        $this->repositorio->favorito($this->acceso($request), $this->contexto($request), $nodo, (bool) $datos['favorito']);

        return back();
    }

    public function contenido(Request $request, int $empresa, string $nodo)
    {
        return $this->repositorio->responder($this->acceso($request), $this->contexto($request), $nodo, $request->routeIs('empresas.documentos.previa'));
    }

    public function descargarVersion(Request $request, int $empresa, string $nodo, int $numero)
    {
        return $this->repositorio->responder($this->acceso($request), $this->contexto($request), $nodo, false, $numero);
    }

    public function cuota(Request $request)
    {
        $datos = $request->validate(['mib' => ['required', 'integer', 'between:1,10485760']]);
        $this->repositorio->configurarCuota($this->acceso($request), $this->contexto($request), (int) $datos['mib'] * 1024 * 1024);

        return back()->with('status', 'Cuota actualizada.');
    }

    public function destinos(Request $request)
    {
        $acceso = $this->acceso($request);
        abort_unless($acceso->administrador(), 403);
        $datos = $request->validate(['padre' => ['nullable', 'uuid']]);
        $padre = $acceso->carpeta($datos['padre'] ?? null);

        return response()->json([
            'carpetas' => $acceso->consulta()->where('padre_id', $padre?->id)->whereNull('blob_id')->whereNull('eliminado_en')
                ->orderBy('nombre_clave')->get(['id', 'nombre']),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function limitePeticion(): int
    {
        $limite = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limite > 0 ? max(1024, $limite - 524288) : (int) config('documentos.maximo_kb') * 1024 * 20;
    }

    private function limiteCarga(): int
    {
        $php = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $configurado = (int) config('documentos.maximo_kb');
        $limitePhp = $php > 0 ? intdiv($php, 1024) : $configurado;

        return max(1, min($configurado, $limitePhp, intdiv($this->limitePeticion(), 1024)));
    }

    private function filtrarBusqueda($consulta, string $termino)
    {
        $termino = strtr(mb_strtolower(trim($termino)), ['!' => '!!', '%' => '!%', '_' => '!_']);
        $patron = "%{$termino}%";

        return $termino === '' ? $consulta->whereRaw('1 = 0') : $consulta->whereNull('eliminado_en')
            ->where(fn ($filtro) => $filtro->whereRaw("nombre_clave LIKE ? ESCAPE '!'", [$patron])
                ->orWhereRaw("lower(descripcion) LIKE ? ESCAPE '!'", [$patron])
                ->orWhereRaw("lower(etiquetas) LIKE ? ESCAPE '!'", [$patron]));
    }

    private function acceso(Request $request): AccesoDocumental
    {
        return new AccesoDocumental($request->attributes->get('membresiaValidada'));
    }

    private function contexto(Request $request): ContextoAuditoria
    {
        $membresia = $request->attributes->get('membresiaValidada');
        $departamento = $membresia->cargo?->departamento;

        return ContextoAuditoria::web($request, $membresia->empresa_id, $departamento?->planta?->sede_id, $departamento?->id);
    }
}
