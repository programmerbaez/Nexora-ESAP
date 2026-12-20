<?php

namespace App\Core\Empresas\Http;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\AlcanceOrganizacion;
use App\Core\Empresas\Aplicacion\ArchivosEmpresa;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Aplicacion\IncorporarEmpresa;
use App\Core\Empresas\Aplicacion\PermisosModulo;
use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Modelos\Membresia;
use App\Core\Empresas\Trabajo\ExportarOrganizacion;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class EmpresaController
{
    public function __construct(private readonly RegistroAuditoria $auditoria) {}

    public function indice(Request $request, ContextoEmpresa $contexto)
    {
        $usuario = $request->user();

        return Inertia::render('empresas/indice', [
            'empresas' => $usuario->membresias()->activa()->with('empresa:id,nombre,pais')->get()
                ->map(fn ($membresia) => [...$membresia->empresa->only('id', 'nombre', 'pais'), 'rol' => $membresia->rol]),
            'activa' => $contexto->activa($request)?->empresa_id,
            'puedeIncorporar' => $usuario->can('incorporar', Empresa::class),
        ]);
    }

    public function seleccionar(Request $request, ContextoEmpresa $contexto)
    {
        $datos = $request->validate(['empresa_id' => ['required', 'integer', 'min:1']]);
        $membresia = $contexto->membresia($request->user(), (int) $datos['empresa_id']);
        abort_unless($membresia, 404);
        $this->auditoria->registrar(ContextoAuditoria::web($request, $membresia->empresa_id), 'organizacion',
            AccionAuditoria::Acceso, 'empresa', $membresia->empresa_id, 'consulta');
        $request->session()->put(ContextoEmpresa::SESION, $membresia->empresa_id);
        $request->session()->forget('dashboard.sede');
        Inertia::clearHistory();

        return to_route('empresas.organizacion', ['empresa' => $membresia->empresa_id]);
    }

    public function asistente()
    {
        Gate::authorize('incorporar', Empresa::class);

        return Inertia::render('empresas/incorporacion', [
            'opciones' => collect(config('empresas'))->only('paises', 'monedas', 'idiomas', 'modulos'),
        ]);
    }

    public function incorporar(DatosIncorporacion $request, IncorporarEmpresa $incorporar, ArchivosEmpresa $archivos)
    {
        $datos = $request->validated();
        $administrador = User::where('email', $datos['administrador'])->whereNotNull('email_verified_at')->first();
        if (! $administrador) {
            throw ValidationException::withMessages(['administrador' => 'Indica el correo de una cuenta previamente verificada.']);
        }
        try {
            $empresa = DB::transaction(function () use ($request, $datos, $administrador, $incorporar, $archivos) {
                $empresa = $incorporar->ejecutar($datos, $administrador);
                $ambito = ContextoAuditoria::web($request, $empresa->id);
                $this->auditoria->registrar($ambito, 'organizacion', AccionAuditoria::Creacion, 'empresa', $empresa->id,
                    'incorporacion', despues: $empresa->getAttributes());
                foreach ($empresa->sedes()->with('plantas.departamentos')->get() as $sede) {
                    $ambitoSede = ContextoAuditoria::web($request, $empresa->id, $sede->id);
                    $this->auditoria->registrar($ambitoSede, 'organizacion', AccionAuditoria::Creacion, 'sede', $sede->id, 'incorporacion');
                    foreach ($sede->plantas as $planta) {
                        $this->auditoria->registrar($ambitoSede, 'organizacion', AccionAuditoria::Creacion, 'planta', $planta->id,
                            'incorporacion', despues: $planta->getAttributes());
                        foreach ($planta->departamentos as $departamento) {
                            $this->auditoria->registrar(ContextoAuditoria::web($request, $empresa->id, $sede->id, $departamento->id),
                                'organizacion', AccionAuditoria::Creacion, 'departamento', $departamento->id,
                                'incorporacion', despues: $departamento->getAttributes());
                        }
                    }
                }
                $membresia = $empresa->membresias()->sole();
                $this->auditoria->registrar($ambito, 'organizacion', AccionAuditoria::CambioPermisos, 'membresia',
                    $membresia->id, 'asignacion', despues: $membresia->getAttributes());
                if (! empty($datos['logo'])) {
                    $archivos->guardarLogo($empresa, $datos['logo'], fn () => $this->auditoria->registrar(
                        $ambito, 'organizacion', AccionAuditoria::Creacion, 'logo', $empresa->id, 'incorporacion', despues: ['configurado' => true],
                    ));
                }

                return $empresa;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['empresa.identificacion_tributaria' => 'Comprueba la identificación tributaria y los códigos repetidos de la estructura.']);
        }

        if ($request->user()->is($administrador)) {
            $request->session()->put(ContextoEmpresa::SESION, $empresa->id);
            $request->session()->forget('dashboard.sede');
            Inertia::clearHistory();

            return to_route('empresas.organizacion', ['empresa' => $empresa->id])->with('status', 'Empresa incorporada.');
        }

        return to_route('empresas.indice')->with('status', 'Empresa incorporada. El administrador designado ya puede seleccionarla.');
    }

    public function organizacion(Request $request)
    {
        $empresa = $this->empresa($request);
        Gate::authorize('view', $empresa);
        $administrar = $request->user()->can('administrar', $empresa);
        $alcance = new AlcanceOrganizacion($request->attributes->get('membresiaValidada'));
        $permisos = new PermisosModulo($alcance->membresia);
        $catalogos = collect(config('empresas.catalogos'))->map(function (array $catalogo) use ($alcance) {
            $columnas = ['id', 'codigo', 'nombre'];
            if (isset($catalogo['campo'])) {
                $columnas[] = $catalogo['campo'];
            }
            if ($catalogo['relacion'] === 'cargos') {
                $columnas[] = 'dashboard_aprueba';
            }
            if ($catalogo['relacion'] === 'sedes') {
                array_push($columnas, 'ciudad', 'direccion');
            }

            return [
                'etiqueta' => $catalogo['etiqueta'],
                'padre' => $catalogo['padre'] ?? null,
                'campo' => $catalogo['campo'] ?? null,
                'filas' => $alcance->consulta($catalogo['relacion'])->orderBy('nombre')->get($columnas),
            ];
        });

        return Inertia::render('empresas/organizacion', [
            'empresa' => [
                ...$empresa->only('id', 'nombre', 'razon_social', 'identificacion_tributaria', 'pais', 'moneda', 'zona_horaria', 'idioma', 'correo_institucional', 'configuracion_documental'),
                'logo' => $empresa->logo ? route('empresas.logo', ['empresa' => $empresa->id, 'v' => sha1($empresa->logo)], false) : null,
            ],
            'modulos' => $empresa->modulos()->orderBy('clave')->pluck('clave')->filter(fn ($clave) => $permisos->permite($clave, 'consultar', $alcance->departamentoId()))->values()->map(fn ($clave) => config("empresas.modulos.{$clave}", $clave)),
            'catalogos' => $catalogos,
            'modulosPermisos' => $administrar ? $empresa->modulos()->orderBy('clave')->pluck('clave')->mapWithKeys(fn ($clave) => [$clave => config("empresas.modulos.{$clave}", $clave)]) : [],
            'administrar' => $administrar,
            'membresias' => $administrar ? $empresa->membresias()->activa()->with(['usuario:id,name,email', 'cargo:id,nombre'])->get()
                ->map(fn ($membresia) => ['id' => $membresia->id, 'rol' => $membresia->rol, 'nombre' => $membresia->usuario->name, 'correo' => $membresia->usuario->email, 'propia' => $membresia->user_id === $request->user()->id, 'cargo' => $membresia->cargo?->nombre, 'roles_modulos' => $membresia->roles_modulos ?? (object) []]) : [],
            'exportaciones' => $empresa->exportaciones()->where('user_id', $request->user()->id)->when(! $alcance->administrador(), fn ($consulta) => $consulta->where(fn ($filtro) => $filtro
                ->where('estado', '!=', 'lista')->orWhere('alcance_datos', $alcance->firmaExportacion())))
                ->latest()->limit(10)->get(['id', 'estado', 'created_at']),
        ]);
    }

    public function catalogo(Request $request, int $empresa, string $catalogo, ?int $registro = null)
    {
        $definicion = config('empresas.catalogos')[$catalogo] ?? null;
        abort_unless($definicion, 404);
        $this->administrar($request, function (Empresa $empresa) use ($request, $definicion, $registro) {
            $relacion = $empresa->{$definicion['relacion']}();
            $fila = $registro === null ? null : $relacion->findOrFail($registro);
            if (is_string($request->input('codigo'))) {
                $request->merge(['codigo' => strtoupper(trim($request->input('codigo')))]);
            }
            $unico = Rule::unique($relacion->getRelated()->getTable(), 'codigo')->where('empresa_id', $empresa->id);
            if ($fila) {
                $unico->ignore($fila);
            }

            $reglas = ['codigo' => ['required', 'regex:/^[A-Z0-9-]{1,24}$/', $unico], 'nombre' => ['required', 'string', 'max:120']];
            if (isset($definicion['padre'])) {
                $padre = config('empresas.catalogos')[$definicion['padre']]['relacion'];
                $reglas[$definicion['campo']] = ['required', 'integer', Rule::exists($empresa->{$padre}()->getRelated()->getTable(), 'id')->where('empresa_id', $empresa->id)];
            } elseif ($definicion['relacion'] === 'sedes') {
                $reglas['ciudad'] = ['required', 'string', 'max:100'];
                $reglas['direccion'] = ['nullable', 'string', 'max:180'];
            }

            if ($definicion['relacion'] === 'cargos') {
                $reglas['dashboard_aprueba'] = ['sometimes', 'boolean'];
            }
            $datos = $request->validate($reglas);
            $antes = $fila?->attributesToArray() ?? [];
            if ($fila) {
                $fila->update($datos);
            } else {
                $fila = $relacion->create($datos);
            }
            $campoPadre = $definicion['campo'] ?? null;
            $movimiento = $campoPadre !== null && array_key_exists($campoPadre, $antes)
                && (int) $antes[$campoPadre] !== (int) $fila->{$campoPadre};
            $accion = $antes === [] ? AccionAuditoria::Creacion : ($movimiento ? AccionAuditoria::Movimiento : AccionAuditoria::Modificacion);
            $entidad = $definicion['entidad'];
            $departamento = match ($entidad) {
                'departamento' => $fila->id,
                'cargo', 'centro-costo' => $fila->departamento_id,
                default => null,
            };
            $sede = match ($entidad) {
                'sede' => $fila->id,
                'planta' => $fila->sede_id,
                'departamento' => $fila->planta->sede_id,
                'cargo', 'centro-costo' => $fila->departamento->planta->sede_id,
                default => null,
            };
            $this->auditoria->registrar(ContextoAuditoria::web($request, $empresa->id, $sede, $departamento), 'organizacion',
                $accion, $entidad, $fila->id, $movimiento ? 'traslado' : 'administracion', $antes, $fila->attributesToArray());
        });

        return back()->with('status', 'Registro de la organización guardado.');
    }

    public function asignar(Request $request)
    {
        $datos = $request->validate(['correo' => ['required', 'email', 'max:254'], 'rol' => ['required', 'in:administrador,integrante'], 'cargo_id' => ['sometimes', 'nullable', 'integer']]);
        $this->administrar($request, function (Empresa $empresa) use ($request, $datos) {
            $usuario = User::where('email', mb_strtolower($datos['correo']))->whereNotNull('email_verified_at')->first();
            if (! $usuario) {
                throw ValidationException::withMessages(['correo' => 'Indica el correo de una cuenta previamente verificada.']);
            }
            if (isset($datos['cargo_id']) && ! $empresa->cargos()->whereKey($datos['cargo_id'])->exists()) {
                throw ValidationException::withMessages(['cargo_id' => 'Selecciona un cargo de esta empresa.']);
            }
            $membresia = $empresa->membresias()->where('user_id', $usuario->id)->first();
            $laboral = DB::table('th_colaboradores')->where(['empresa_id' => $empresa->id, 'user_id' => $usuario->id])->first();
            abort_if($laboral && $laboral->baja_en !== null, 422, 'La cuenta está vinculada a un colaborador retirado.');
            abort_if($laboral && array_key_exists('cargo_id', $datos) && (int) $datos['cargo_id'] !== (int) $laboral->cargo_id, 422, 'Reasigna el cargo desde Talento Humano.');
            if ($membresia && $datos['rol'] !== 'administrador') {
                $this->conservarAdministrador($empresa, $membresia);
            }

            $antes = $membresia ? $this->estadoMembresia($membresia) : [];
            $vinculo = $empresa->membresias()->updateOrCreate(['user_id' => $usuario->id], ['rol' => $datos['rol'], 'revocada_en' => null, ...(($membresia?->revocada_en !== null || $membresia?->rol !== $datos['rol']) ? ['roles_modulos' => null] : []), ...array_intersect_key($datos, ['cargo_id' => true])]);
            $reactivada = $antes['revocada'] ?? false;
            $this->auditoria->registrar($this->ambitoMembresia($request, $vinculo), 'organizacion',
                $reactivada ? AccionAuditoria::Restauracion : AccionAuditoria::CambioPermisos,
                'membresia', $vinculo->id, $reactivada ? 'reactivacion' : 'asignacion', $antes, $this->estadoMembresia($vinculo));
        });

        return back()->with('status', 'Membresía guardada.');
    }

    public function permisosModulo(Request $request, int $empresa, int $membresia)
    {
        $datos = $request->validate([
            'modulo' => ['required', 'string', Rule::in(array_keys(config('empresas.modulos')))],
            'rol' => ['required', Rule::in([...array_keys(PermisosModulo::ROLES), 'ninguno'])],
        ]);
        $this->administrar($request, function (Empresa $empresa) use ($request, $membresia, $datos) {
            $vinculo = $empresa->membresias()->activa()->findOrFail($membresia);
            abort_unless($vinculo->rol === 'integrante', 403);
            abort_unless($empresa->modulos()->where('clave', $datos['modulo'])->exists(), 404);
            $roles = $vinculo->roles_modulos ?? [];
            $antes = $roles[$datos['modulo']] ?? 'ninguno';
            if ($datos['rol'] === 'ninguno') {
                unset($roles[$datos['modulo']]);
            } else {
                $roles[$datos['modulo']] = $datos['rol'];
            }
            $vinculo->update(['roles_modulos' => $roles]);
            $this->auditoria->registrar($this->ambitoMembresia($request, $vinculo), $datos['modulo'],
                AccionAuditoria::CambioPermisos, 'permiso-modulo', $vinculo->id, 'asignacion',
                ['rol' => $antes], ['rol' => $datos['rol']]);
        });

        return back()->with('status', 'Permiso del módulo guardado.');
    }

    public function revocar(Request $request, int $empresa, int $membresia)
    {
        $this->administrar($request, function (Empresa $empresa) use ($request, $membresia) {
            $vinculo = $empresa->membresias()->activa()->findOrFail($membresia);
            $this->conservarAdministrador($empresa, $vinculo);
            $antes = $this->estadoMembresia($vinculo);
            $vinculo->update(['revocada_en' => now()]);
            $this->auditoria->registrar($this->ambitoMembresia($request, $vinculo), 'organizacion',
                AccionAuditoria::CambioPermisos, 'membresia', $vinculo->id, 'revocacion', $antes, $this->estadoMembresia($vinculo));
        });

        return back()->with('status', 'Membresía revocada.');
    }

    public function guardarLogo(Request $request, ArchivosEmpresa $archivos)
    {
        $this->administrar($request, function (Empresa $empresa) use ($request, $archivos) {
            $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048']]);
            $previo = $empresa->logo !== null;
            $archivos->guardarLogo($empresa, $request->file('logo'), fn () => $this->auditoria->registrar(
                ContextoAuditoria::web($request, $empresa->id), 'organizacion',
                $previo ? AccionAuditoria::Modificacion : AccionAuditoria::Creacion, 'logo',
                $empresa->id, 'administracion', ['configurado' => $previo], ['configurado' => true],
            ));
        });

        return back()->with('status', 'Logotipo actualizado.');
    }

    public function logo(Request $request, ArchivosEmpresa $archivos)
    {
        $empresa = $this->empresa($request);
        Gate::authorize('view', $empresa);
        $ruta = $archivos->logo($empresa);
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->response($ruta, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function exportar(Request $request)
    {
        $empresa = $this->empresa($request);
        Gate::authorize('view', $empresa);
        $correlacion = ContextoAuditoria::correlacion($request);
        $exportacion = DB::transaction(function () use ($empresa, $request) {
            $exportacion = $empresa->exportaciones()->create(['user_id' => $request->user()->id, 'estado' => 'pendiente']);
            $this->auditoria->registrar($this->ambitoMembresia($request, $request->attributes->get('membresiaValidada')),
                'organizacion', AccionAuditoria::Exportacion, 'exportacion', $exportacion->id, 'solicitud',
                despues: ['estado' => 'pendiente']);

            return $exportacion;
        });
        ExportarOrganizacion::dispatch($empresa->id, $request->user()->id, $exportacion->id, $correlacion);

        return back()->with('status', 'Se solicitó la exportación. Actualiza la lista para comprobar su estado.');
    }

    public function descargar(Request $request, ArchivosEmpresa $archivos, int $empresaId, string $exportacion)
    {
        $empresa = $this->empresa($request);
        Gate::authorize('view', $empresa);
        $archivo = $empresa->exportaciones()->where('user_id', $request->user()->id)->where('estado', 'lista')->findOrFail($exportacion);
        $alcance = new AlcanceOrganizacion($request->attributes->get('membresiaValidada'));
        abort_unless($alcance->administrador() || $archivo->alcance_datos === $alcance->firmaExportacion(), 404);
        $ruta = $archivos->exportacion($archivo);
        abort_unless(Storage::disk('local')->exists($ruta), 404);

        $this->auditoria->registrar($this->ambitoMembresia($request, $request->attributes->get('membresiaValidada')),
            'organizacion', AccionAuditoria::Descarga, 'exportacion', $archivo->id, 'consulta');

        return Storage::disk('local')->download($ruta, 'organizacion.csv', ['X-Content-Type-Options' => 'nosniff']);
    }

    private function ambitoMembresia(Request $request, Membresia $membresia): ContextoAuditoria
    {
        $departamento = $membresia->cargo?->departamento;

        return ContextoAuditoria::web($request, $membresia->empresa_id, $departamento?->planta?->sede_id, $departamento?->id);
    }

    private function estadoMembresia(Membresia $membresia): array
    {
        return [...$membresia->getAttributes(), 'roles_modulos' => $membresia->roles_modulos ?? [], 'revocada' => $membresia->revocada_en !== null];
    }

    private function empresa(Request $request): Empresa
    {
        return $request->attributes->get('empresaValidada');
    }

    private function administrar(Request $request, Closure $operacion): void
    {
        DB::transaction(function () use ($request, $operacion) {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail($this->empresa($request)->id);
            Gate::authorize('administrar', $empresa);
            $operacion($empresa);
        });
    }

    private function conservarAdministrador(Empresa $empresa, Membresia $membresia): void
    {
        if ($membresia->rol === 'administrador' && $membresia->revocada_en === null && ! $empresa->membresias()
            ->activa()->where('rol', 'administrador')->whereKeyNot($membresia->id)->exists()) {
            throw ValidationException::withMessages(['membresia' => 'La empresa debe conservar al menos un administrador activo.']);
        }
    }
}
