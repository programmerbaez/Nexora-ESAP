<?php

use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use Illuminate\Support\Facades\Artisan;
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
