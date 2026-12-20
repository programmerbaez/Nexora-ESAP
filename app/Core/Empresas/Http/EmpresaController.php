<?php

namespace App\Core\Empresas\Http;

use App\Core\Empresas\Aplicacion\AlcanceOrganizacion;
use App\Core\Empresas\Aplicacion\ArchivosEmpresa;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Aplicacion\IncorporarEmpresa;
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
            $empresa = DB::transaction(function () use ($datos, $administrador, $incorporar, $archivos) {
                $empresa = $incorporar->ejecutar($datos, $administrador);
                if (! empty($datos['logo'])) {
                    $archivos->guardarLogo($empresa, $datos['logo']);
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
            'modulos' => $empresa->modulos()->orderBy('clave')->pluck('clave')->map(fn ($clave) => config("empresas.modulos.{$clave}", $clave)),
            'catalogos' => $catalogos,
            'administrar' => $administrar,
            'membresias' => $administrar ? $empresa->membresias()->activa()->with(['usuario:id,name,email', 'cargo:id,nombre'])->get()
                ->map(fn ($membresia) => ['id' => $membresia->id, 'rol' => $membresia->rol, 'nombre' => $membresia->usuario->name, 'correo' => $membresia->usuario->email, 'propia' => $membresia->user_id === $request->user()->id, 'cargo' => $membresia->cargo?->nombre]) : [],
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
            $fila ? $fila->update($datos) : $relacion->create($datos);
        });

        return back()->with('status', 'Registro de la organización guardado.');
    }

    public function asignar(Request $request)
    {
        $datos = $request->validate(['correo' => ['required', 'email', 'max:254'], 'rol' => ['required', 'in:administrador,integrante'], 'cargo_id' => ['sometimes', 'nullable', 'integer']]);
        $this->administrar($request, function (Empresa $empresa) use ($datos) {
            $usuario = User::where('email', mb_strtolower($datos['correo']))->whereNotNull('email_verified_at')->first();
            if (! $usuario) {
                throw ValidationException::withMessages(['correo' => 'Indica el correo de una cuenta previamente verificada.']);
            }
            if (isset($datos['cargo_id']) && ! $empresa->cargos()->whereKey($datos['cargo_id'])->exists()) {
                throw ValidationException::withMessages(['cargo_id' => 'Selecciona un cargo de esta empresa.']);
            }
            $membresia = $empresa->membresias()->where('user_id', $usuario->id)->first();
            if ($membresia && $datos['rol'] !== 'administrador') {
                $this->conservarAdministrador($empresa, $membresia);
            }

            $empresa->membresias()->updateOrCreate(['user_id' => $usuario->id], ['rol' => $datos['rol'], 'revocada_en' => null, ...array_intersect_key($datos, ['cargo_id' => true])]);
        });

        return back()->with('status', 'Membresía guardada.');
    }

    public function revocar(Request $request, int $empresa, int $membresia)
    {
        $this->administrar($request, function (Empresa $empresa) use ($membresia) {
            $vinculo = $empresa->membresias()->activa()->findOrFail($membresia);
            $this->conservarAdministrador($empresa, $vinculo);
            $vinculo->update(['revocada_en' => now()]);
        });

        return back()->with('status', 'Membresía revocada.');
    }

    public function guardarLogo(Request $request, ArchivosEmpresa $archivos)
    {
        $this->administrar($request, function (Empresa $empresa) use ($request, $archivos) {
            $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048']]);
            $archivos->guardarLogo($empresa, $request->file('logo'));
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
        $exportacion = $empresa->exportaciones()->create(['user_id' => $request->user()->id, 'estado' => 'pendiente']);
        ExportarOrganizacion::dispatch($empresa->id, $request->user()->id, $exportacion->id);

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

        return Storage::disk('local')->download($ruta, 'organizacion.csv', ['X-Content-Type-Options' => 'nosniff']);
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
