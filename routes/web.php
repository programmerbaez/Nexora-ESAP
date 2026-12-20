<?php

use App\Core\Auditoria\AuditoriaController;
use App\Core\Dashboard\DashboardController;
use App\Core\Empresas\Http\EmpresaController;
use App\Core\Empresas\Http\ExigirEmpresaActiva;
use App\Core\Presentation\Http\Controllers\CuentaController;
use App\Core\Presentation\Http\Controllers\PortalController;
use App\Modules\Administracion\Presentacion\AdministracionController;
use App\Modules\Calidad\Presentacion\CalidadController;
use App\Modules\Documentos\Presentacion\AlmacenesController;
use App\Modules\Documentos\Presentacion\DropboxWebhookController;
use App\Modules\Documentos\Presentacion\ObjetosWebhookController;
use App\Modules\Documentos\Presentacion\RepositorioController;
use App\Modules\Mensajeria\Presentacion\ComunicacionesController;
use App\Modules\Produccion\Presentacion\ProduccionController;
use App\Modules\TalentoHumano\Presentacion\TalentoController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

foreach (collect(config('portal.paginas'))->except(['acceso', 'dashboard']) as $pagina => $contenido) {
    $ruta = Route::get($contenido['ruta'], PortalController::class)->defaults('pagina', $pagina);

    match ($pagina) {
        'inicio' => $ruta->name('inicio'),
        default => $ruta->name('portal.'.$pagina),
    };
}

Route::middleware(['auth', 'auth.session', 'verified', 'inertia.encrypt'])->prefix('dashboard')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/contexto', [DashboardController::class, 'seleccionar'])->name('dashboard.contexto');
    Route::patch('/preferencias', [DashboardController::class, 'personalizar'])->name('dashboard.preferencias');
    Route::get('/buscar', [DashboardController::class, 'buscar'])->middleware('throttle:30,1')->name('dashboard.buscar');
});

Route::middleware(['auth', 'auth.session', 'verified', 'inertia.encrypt'])->prefix('cuenta')->group(function () {
    Route::get('/', [CuentaController::class, 'perfil'])->name('cuenta.perfil');
    Route::patch('/', [CuentaController::class, 'actualizar'])->name('cuenta.actualizar');
    Route::patch('/tema', [CuentaController::class, 'tema'])->name('cuenta.tema');
    Route::get('/foto', [CuentaController::class, 'foto'])->name('cuenta.foto');
    Route::post('/foto', [CuentaController::class, 'guardarFoto'])->name('cuenta.guardar-foto');
    Route::delete('/foto', [CuentaController::class, 'quitarFoto'])->name('cuenta.quitar-foto');
    Route::middleware('password.confirm')->group(function () {
        Route::get('/seguridad', [CuentaController::class, 'seguridad'])->name('cuenta.seguridad');
        Route::delete('/sesiones/{clave}', [CuentaController::class, 'revocar'])->where('clave', '[a-f0-9]{64}')->name('cuenta.revocar');
        Route::post('/invitaciones', [CuentaController::class, 'invitar'])->middleware('throttle:10,1')->name('cuenta.invitar');
    });
});

Route::middleware(['auth', 'auth.session', 'verified', 'inertia.encrypt'])->prefix('empresas')->name('empresas.')->group(function () {
    Route::get('/', [EmpresaController::class, 'indice'])->name('indice');
    Route::post('/contexto', [EmpresaController::class, 'seleccionar'])->name('contexto');
    Route::get('/incorporar', [EmpresaController::class, 'asistente'])->name('asistente');
    Route::post('/incorporar', [EmpresaController::class, 'incorporar'])->name('incorporar');
    Route::prefix('{empresa}')->where(['empresa' => '[0-9]+'])->middleware(ExigirEmpresaActiva::class)->group(function () {
        Route::prefix('calidad')->name('calidad.')->middleware('throttle:120,1')->group(function () {
            Route::get('/', [CalidadController::class, 'index'])->name('index');
            Route::get('/datos', [CalidadController::class, 'datos'])->name('datos');
            Route::post('/especificaciones', [CalidadController::class, 'especificacion'])->name('especificacion');
            Route::post('/planes', [CalidadController::class, 'plan'])->name('plan');
            Route::post('/inspecciones', [CalidadController::class, 'abrir'])->name('abrir');
            Route::post('/inspecciones/{id}/muestras', [CalidadController::class, 'muestra'])->whereNumber('id')->name('muestra');
            Route::post('/inspecciones/{id}/decision', [CalidadController::class, 'decidir'])->whereNumber('id')->name('decidir');
            Route::post('/capa/{id}/{evento}', [CalidadController::class, 'capa'])->whereNumber('id')->whereIn('evento', ['planificar', 'ejecutar', 'verificar', 'cerrar'])->name('capa');
        });
        Route::prefix('produccion')->name('produccion.')->middleware('throttle:120,1')->group(function () {
            Route::get('/', [ProduccionController::class, 'index'])->name('index');
            Route::get('/datos', [ProduccionController::class, 'datos'])->name('datos');
            Route::get('/genealogia/{id}', [ProduccionController::class, 'genealogia'])->whereNumber('id')->name('genealogia');
            Route::post('/lineas', [ProduccionController::class, 'linea'])->name('linea');
            Route::post('/recetas', [ProduccionController::class, 'receta'])->name('receta');
            Route::post('/ordenes', [ProduccionController::class, 'planificar'])->name('planificar');
            Route::post('/ordenes/{id}/iniciar', [ProduccionController::class, 'iniciar'])->whereNumber('id')->name('iniciar');
            Route::post('/ordenes/{id}/paradas', [ProduccionController::class, 'parada'])->whereNumber('id')->name('parada');
            Route::post('/ordenes/{id}/cerrar', [ProduccionController::class, 'cerrar'])->whereNumber('id')->name('cerrar');
            Route::post('/ordenes/{id}/revertir', [ProduccionController::class, 'revertir'])->whereNumber('id')->name('revertir');
        });
        Route::prefix('talento-humano')->name('talento-humano.')->middleware('throttle:120,1')->group(function () {
            Route::get('/', [TalentoController::class, 'index'])->name('index');
            Route::get('/datos', [TalentoController::class, 'datos'])->name('datos');
            Route::get('/disponibilidad', [TalentoController::class, 'disponibilidad'])->name('disponibilidad');
            Route::post('/colaboradores', [TalentoController::class, 'guardar'])->name('crear');
            Route::put('/colaboradores/{id}', [TalentoController::class, 'guardar'])->whereNumber('id')->name('editar');
            Route::patch('/colaboradores/{id}/baja', [TalentoController::class, 'baja'])->whereNumber('id')->name('baja');
            Route::post('/colaboradores/{id}/expedientes', [TalentoController::class, 'expediente'])->whereNumber('id')->name('expediente');
            Route::post('/turnos', [TalentoController::class, 'turno'])->name('turno');
            Route::patch('/turnos/{id}/cancelar', [TalentoController::class, 'cancelarTurno'])->whereNumber('id')->name('turno.cancelar');
            Route::post('/ausencias', [TalentoController::class, 'ausencia'])->name('ausencia');
            Route::post('/ausencias/{id}/decision', [TalentoController::class, 'decidir'])->whereNumber('id')->name('ausencia.decidir');
            Route::post('/competencias', [TalentoController::class, 'competencia'])->name('competencia');
            Route::put('/competencias/{id}', [TalentoController::class, 'competencia'])->whereNumber('id')->name('competencia.editar');
            Route::post('/formaciones', [TalentoController::class, 'formar'])->name('formacion');
            Route::patch('/formaciones/{id}/revocar', [TalentoController::class, 'revocarFormacion'])->whereNumber('id')->name('formacion.revocar');
        });
        Route::prefix('administracion')->name('administracion.')->middleware('throttle:120,1')->group(function () {
            Route::get('/', [AdministracionController::class, 'index'])->name('index');
            Route::get('/datos', [AdministracionController::class, 'datos'])->name('datos');
            Route::post('/catalogos/{catalogo}', [AdministracionController::class, 'catalogo'])->name('catalogo.crear');
            Route::put('/catalogos/{catalogo}/{id}', [AdministracionController::class, 'catalogo'])->whereNumber('id')->name('catalogo.editar');
            Route::post('/solicitudes', [AdministracionController::class, 'solicitar'])->name('solicitar');
            Route::post('/solicitudes/{id}/decision', [AdministracionController::class, 'decidir'])->whereNumber('id')->name('decidir');
            Route::post('/solicitudes/{id}/cumplir', [AdministracionController::class, 'cumplir'])->whereNumber('id')->name('cumplir');
            Route::post('/solicitudes/{id}/revertir', [AdministracionController::class, 'revertir'])->whereNumber('id')->name('revertir');
            Route::post('/movimientos', [AdministracionController::class, 'mover'])->name('mover');
        });
        Route::prefix('comunicaciones')->name('comunicaciones.')->middleware('throttle:120,1')->group(function () {
            Route::get('/', [ComunicacionesController::class, 'index'])->name('index');
            Route::get('/datos', [ComunicacionesController::class, 'datos'])->name('datos');
            Route::post('/conversaciones', [ComunicacionesController::class, 'crear'])->name('crear');
            Route::get('/conversaciones/{conversacion}/mensajes', [ComunicacionesController::class, 'historial'])->whereNumber('conversacion')->name('historial');
            Route::post('/conversaciones/{conversacion}/mensajes', [ComunicacionesController::class, 'enviar'])->whereNumber('conversacion')->name('enviar');
            Route::patch('/conversaciones/{conversacion}/lectura', [ComunicacionesController::class, 'leerConversacion'])->whereNumber('conversacion')->name('leer');
            Route::post('/anuncios', [ComunicacionesController::class, 'publicar'])->name('anuncios');
            Route::patch('/anuncios/{id}/lectura', [ComunicacionesController::class, 'leerAnuncio'])->whereNumber('id')->name('anuncio.leer');
            Route::patch('/notificaciones/{id}/lectura', [ComunicacionesController::class, 'leerNotificacion'])->whereNumber('id')->name('notificacion.leer');
            Route::patch('/preferencias', [ComunicacionesController::class, 'preferencias'])->name('preferencias');
            Route::post('/plantillas', [ComunicacionesController::class, 'plantilla'])->name('plantillas');
            Route::post('/solicitudes', [ComunicacionesController::class, 'solicitar'])->name('solicitudes');
            Route::post('/solicitudes/{id}/decision', [ComunicacionesController::class, 'decidir'])->whereNumber('id')->name('decidir');
        });
        Route::prefix('documentos')->name('documentos.')->group(function () {
            Route::get('/', [RepositorioController::class, 'explorar'])->name('explorar');
            Route::prefix('almacenamiento')->name('almacenes.')->group(function () {
                Route::get('/', [AlmacenesController::class, 'index'])->name('index');
                Route::middleware(['password.confirm', 'throttle:20,1'])->group(function () {
                    Route::post('/conectar', [AlmacenesController::class, 'conectar'])->name('conectar');
                    Route::post('/operar', [AlmacenesController::class, 'operar'])->name('operar');
                    Route::post('/dropbox', [AlmacenesController::class, 'iniciarDropbox'])->block()->name('dropbox.iniciar');
                    Route::get('/dropbox/regreso', [AlmacenesController::class, 'regresarDropbox'])->block()->name('dropbox.regreso');
                });
            });
            Route::get('/destinos', [RepositorioController::class, 'destinos'])->name('destinos');
            Route::post('/carpetas', [RepositorioController::class, 'carpeta'])->name('carpeta');
            Route::post('/cargas', [RepositorioController::class, 'cargar'])->name('cargar');
            Route::patch('/cuota', [RepositorioController::class, 'cuota'])->name('cuota');
            Route::prefix('{nodo}')->where(['nodo' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'])->group(function () {
                Route::get('/descargar', [RepositorioController::class, 'contenido'])->name('descargar');
                Route::get('/versiones', [RepositorioController::class, 'historial'])->name('historial');
                Route::get('/versiones/{numero}/descargar', [RepositorioController::class, 'descargarVersion'])->whereNumber('numero')->name('version.descargar');
                Route::get('/versiones/{numero}/texto', [RepositorioController::class, 'texto'])->whereNumber('numero')->name('texto');
                Route::post('/versiones', [RepositorioController::class, 'versionar'])->name('versionar');
                Route::get('/previa', [RepositorioController::class, 'contenido'])->name('previa');
                Route::patch('/', [RepositorioController::class, 'actualizar'])->name('actualizar');
                Route::post('/traslado', [RepositorioController::class, 'trasladar'])->name('trasladar');
                Route::delete('/', [RepositorioController::class, 'papelera'])->name('eliminar');
                Route::post('/restaurar', [RepositorioController::class, 'papelera'])->name('restaurar');
                Route::delete('/purga', [RepositorioController::class, 'purgar'])->name('purgar');
                Route::patch('/permiso', [RepositorioController::class, 'permiso'])->name('permiso');
                Route::patch('/favorito', [RepositorioController::class, 'favorito'])->name('favorito');
            });
        });
        Route::prefix('auditoria')->name('auditoria.')->middleware('throttle:auditoria-consulta')->group(function () {
            Route::get('/', [AuditoriaController::class, 'index'])->name('index');
            Route::get('/exportar', [AuditoriaController::class, 'exportar'])->middleware('throttle:auditoria-exportar')->name('exportar');
            Route::get('/integridad', [AuditoriaController::class, 'integridad'])->middleware('throttle:auditoria-integridad')->name('integridad');
            Route::patch('/retencion', [AuditoriaController::class, 'retencion'])->name('retencion');
        });
        Route::get('/', [EmpresaController::class, 'organizacion'])->name('organizacion');
        Route::post('/catalogos/{catalogo}', [EmpresaController::class, 'catalogo'])->name('catalogo.crear');
        Route::put('/catalogos/{catalogo}/{registro}', [EmpresaController::class, 'catalogo'])->whereNumber('registro')->name('catalogo.editar');
        Route::post('/membresias', [EmpresaController::class, 'asignar'])->name('membresias.asignar');
        Route::patch('/membresias/{membresia}/permisos-modulo', [EmpresaController::class, 'permisosModulo'])->whereNumber('membresia')->middleware('password.confirm')->name('membresias.permisos-modulo');
        Route::delete('/membresias/{membresia}', [EmpresaController::class, 'revocar'])->whereNumber('membresia')->name('membresias.revocar');
        Route::post('/logo', [EmpresaController::class, 'guardarLogo'])->name('logo.guardar');
        Route::get('/logo', [EmpresaController::class, 'logo'])->name('logo');
        Route::post('/exportaciones', [EmpresaController::class, 'exportar'])->middleware('throttle:10,1')->name('exportar');
        Route::get('/exportaciones/{exportacion}', [EmpresaController::class, 'descargar'])->whereUuid('exportacion')->name('descargar');
    });
});

Route::get('/desarrollo/componentes', function () {
    abort_unless(app()->environment('local'), 404);

    return Inertia::render('componentes');
})->name('desarrollo.componentes');

Route::get('/up', fn () => response()->json(['estado' => 'operativo']))
    ->withoutMiddleware('web')
    ->name('salud');

Route::get('/integraciones/dropbox/webhook', [DropboxWebhookController::class, 'verificar']);
Route::post('/integraciones/dropbox/webhook', [DropboxWebhookController::class, 'recibir'])
    ->withoutMiddleware(ValidateCsrfToken::class);

Route::post('/integraciones/objetos/{tipo}/{empresa}/webhook', ObjetosWebhookController::class)
    ->whereIn('tipo', ['s3', 'minio'])->whereNumber('empresa')
    ->withoutMiddleware(ValidateCsrfToken::class);
