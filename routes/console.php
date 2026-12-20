<?php

use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Modelos\Empresa;
use Illuminate\Support\Facades\Artisan;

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
