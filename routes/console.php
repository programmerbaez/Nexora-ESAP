<?php

use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Aprobaciones\Aplicacion\AprobacionesInternas;
use App\Modules\Documentos\Aplicacion\EscanearDocumentos;
use App\Modules\Documentos\Aplicacion\GestionAlmacenes;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use App\Modules\Documentos\Infraestructura\FabricaAlmacenes;
use App\Modules\Documentos\Trabajo\SincronizarAlmacen;
use App\Modules\Notificaciones\Aplicacion\NotificacionesInternas;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('nexora:auditoria {empresa : Identificador de la empresa} {--aplicar-retencion : Retira hasta 1000 eventos vencidos}', function (RegistroAuditoria $registro) {
    $empresa = $this->argument('empresa');
    if (! is_string($empresa) || ! ctype_digit($empresa) || ! Empresa::whereKey($empresa)->exists()) {
        $this->error('Indica una empresa existente.');

        return 1;
    }
    if ($this->option('aplicar-retencion')) {
        $total = $registro->aplicarRetencion((int) $empresa);
        $this->info("Eventos retirados conforme a la política: {$total}.");

        return 0;
    }

    if (! $registro->verificar((int) $empresa)) {
        $this->error('La cadena de auditoría no supera la verificación.');

        return 1;
    }

    $this->info('Cadena de auditoría verificada.');

    return 0;
})->purpose('Verifica la integridad o aplica la política de retención de una empresa');

Artisan::command('nexora:documentos-seguridad {empresa} {blob?} {--veredicto=} {--sha256=}', function (RepositorioDocumental $repositorio) {
    $empresa = $this->argument('empresa');
    if (! is_string($empresa) || ! ctype_digit($empresa) || ! Empresa::whereKey($empresa)->exists()) {
        $this->error('Indica una empresa existente.');

        return 1;
    }
    $blob = $this->argument('blob');
    $estado = $this->option('veredicto');
    $huella = strtolower((string) $this->option('sha256'));
    if ($blob === null && $estado === null && $huella === '') {
        $pendientes = $repositorio->blobs((int) $empresa)->where('estado', 'cuarentena')->orderBy('id')->get(['id', 'sha256', 'bytes']);
        $this->table(['Contenido', 'SHA-256', 'Bytes'], $pendientes->map(fn ($fila) => (array) $fila)->all());

        return 0;
    }

    $contexto = new ContextoAuditoria((int) $empresa, null, null, null, (string) Str::uuid(), 'consola');
    if (! is_string($blob) || ! Str::isUuid($blob) || ! preg_match('/^[a-f0-9]{64}$/D', $huella)
        || ! is_string($estado) || ! $repositorio->dictaminar($contexto, $blob, $huella, $estado)) {
        $this->error('Indica un contenido en cuarentena de esta empresa, su SHA-256 correcto y un veredicto limpio o rechazado.');

        return 1;
    }

    $this->info('Veredicto registrado en el repositorio y en auditoría.');

    return 0;
})->purpose('Lista la cuarentena documental o registra el resultado de una revisión de seguridad');

Artisan::command('nexora:documentos-escanear {empresa?} {--limite=10}', function (EscanearDocumentos $escaneo) {
    if (! config('documentos.analizador.activo')) {
        $this->error('El análisis automático está desactivado.');

        return 1;
    }
    $empresa = $this->argument('empresa');
    $limite = $this->option('limite');
    if (($empresa !== null && (! ctype_digit((string) $empresa) || ! Empresa::whereKey($empresa)->exists()))
        || ! ctype_digit((string) $limite) || (int) $limite < 1 || (int) $limite > 50) {
        $this->error('Indica una empresa existente (opcional) y un límite de 1 a 50 contenidos.');

        return 1;
    }
    $totales = $escaneo->ejecutar($empresa === null ? null : (int) $empresa, (int) $limite);
    $this->info('Análisis documental: '.json_encode($totales, JSON_THROW_ON_ERROR));

    return $totales['error'] > 0 ? 1 : 0;
})->purpose('Analiza contenidos en cuarentena sin liberar archivos si el análisis falla');

Schedule::command('nexora:documentos-escanear')->everyMinute()->withoutOverlapping(30)
    ->when(fn () => config('documentos.analizador.activo'));

Schedule::call(function () {
    foreach (DB::table('documentos_almacenes_principales')->where('tipo', '!=', 'local')->orderBy('empresa_id')->cursor() as $registro) {
        SincronizarAlmacen::dispatch((int) $registro->empresa_id);
    }
})->name('documentos:sincronizar')->everyMinute()->withoutOverlapping();

Artisan::command('nexora:documentos-migrar {empresa} {usuario} {proveedor}', function (GestionAlmacenes $gestion, FabricaAlmacenes $fabrica) {
    $empresa = $this->argument('empresa');
    $usuario = $this->argument('usuario');
    $tipo = $this->argument('proveedor');
    if (! ctype_digit($empresa) || ! ctype_digit($usuario) || ! in_array($tipo, ['local', 'dropbox', 's3', 'minio'], true)) {
        $this->error('Indica una empresa, un administrador empresarial y un proveedor válidos.');

        return 1;
    }
    $empresa = (int) $empresa;
    $usuario = (int) $usuario;
    try {
        $origen = $fabrica->principal($empresa);
        $gestion->administrar($empresa, $usuario, $tipo, 'migrar', fn () => $gestion->migrar($empresa, $tipo, $origen));
    } catch (ErrorAlmacen $error) {
        $this->error($error->getMessage());

        return 1;
    }
    $this->info('Proveedor principal verificado y guardado.');

    return 0;
})->purpose('Migra y verifica el almacenamiento documental en una ventana de mantenimiento');

Artisan::command('nexora:comunicaciones-procesar', function (AprobacionesInternas $aprobaciones, NotificacionesInternas $notificaciones) {
    $vencidas = $aprobaciones->vencer();
    $total = $notificaciones->procesar();
    $this->info("Solicitudes vencidas: {$vencidas}. Eventos procesados: {$total}.");

    return 0;
})->purpose('Procesa vencimientos y eventos persistidos de comunicaciones');

Schedule::command('nexora:comunicaciones-procesar')->everyMinute()->withoutOverlapping();
