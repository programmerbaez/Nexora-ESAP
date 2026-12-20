<?php

namespace App\Modules\Documentos\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Auditoria\ResultadoAuditoria;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EscanearDocumentos
{
    public function __construct(
        private readonly AlmacenDocumental $almacen,
        private readonly AnalizadorDocumental $analizador,
        private readonly RepositorioDocumental $repositorio,
        private readonly RegistroAuditoria $auditoria,
    ) {}

    public function ejecutar(?int $empresa, int $limite): array
    {
        $totales = ['limpio' => 0, 'rechazado' => 0, 'error' => 0];
        $pendientes = DB::table('documentos_blobs')->where('estado', 'cuarentena')
            ->when($empresa !== null, fn ($consulta) => $consulta->where('empresa_id', $empresa))
            ->where(fn ($consulta) => $consulta->whereNull('escaneo_reintentar_en')->orWhere('escaneo_reintentar_en', '<=', now()))
            ->orderBy('id')->limit($limite)->get(['empresa_id', 'id', 'sha256']);

        foreach ($pendientes as $blob) {
            $empresaId = (int) $blob->empresa_id;
            $contexto = new ContextoAuditoria($empresaId, null, null, null, (string) Str::uuid(), 'consola');
            try {
                $flujo = $this->almacen->flujoVerificado($empresaId, $blob->id);
                try {
                    $estado = $this->analizador->analizar($flujo);
                } finally {
                    fclose($flujo);
                }
                if (in_array($estado, ['limpio', 'rechazado'], true)
                    && $this->repositorio->dictaminar($contexto, $blob->id, $blob->sha256, $estado)) {
                    $totales[$estado]++;

                    continue;
                }
            } catch (ErrorAlmacen) {
                // Nunca se libera contenido ausente, alterado o inaccesible.
            }

            DB::transaction(function () use ($empresaId, $blob, $contexto) {
                DB::table('empresas')->where('id', $empresaId)->lockForUpdate()->first();
                $actualizado = $this->repositorio->blobs($empresaId)->where(['id' => $blob->id, 'estado' => 'cuarentena', 'sha256' => $blob->sha256])
                    ->update(['escaneo_reintentar_en' => now()->addMinutes(5)]);
                if ($actualizado) {
                    $this->auditoria->registrar($contexto, 'documentos', AccionAuditoria::Modificacion, 'contenido-documental', $blob->id,
                        'escaneo', [], ['estado' => 'cuarentena', 'sha256' => $blob->sha256], ResultadoAuditoria::Error);
                }
            });
            $totales['error']++;
        }

        return $totales;
    }
}
