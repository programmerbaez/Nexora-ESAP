<?php

namespace App\Core\Empresas\Trabajo;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Auditoria\ResultadoAuditoria;
use App\Core\Empresas\Aplicacion\AlcanceOrganizacion;
use App\Core\Empresas\Aplicacion\ArchivosEmpresa;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Modelos\ExportacionEmpresa;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ExportarOrganizacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public readonly string $correlacion;

    public function __construct(public readonly int $empresaId, public readonly int $usuarioId, public readonly string $exportacionId, ?string $correlacion = null)
    {
        $this->correlacion = $correlacion ?? (string) Str::uuid();
    }

    public function handle(ContextoEmpresa $contexto, ArchivosEmpresa $archivos, RegistroAuditoria $auditoria): void
    {
        DB::transaction(function () use ($contexto, $archivos, $auditoria) {
            $empresa = Empresa::query()->lockForUpdate()->find($this->empresaId);
            $exportacion = $empresa?->exportaciones()->where('user_id', $this->usuarioId)->find($this->exportacionId);
            if (! $exportacion || $exportacion->estado !== 'pendiente') {
                return;
            }

            $usuario = User::find($this->usuarioId);
            $membresia = $usuario ? $contexto->membresia($usuario, $this->empresaId) : null;
            if (! $membresia) {
                $exportacion->update(['estado' => 'rechazada']);
                $this->auditar($auditoria, 'rechazada', ResultadoAuditoria::Denegado);

                return;
            }

            $alcance = new AlcanceOrganizacion($membresia);
            $flujo = fopen('php://temp', 'w+b');
            try {
                fputcsv($flujo, ['Catálogo', 'Código', 'Nombre', 'Referencia interna'], ',', '"', '');
                foreach (config('empresas.catalogos') as $catalogo) {
                    foreach ($alcance->consulta($catalogo['relacion'])->orderBy('id')->cursor() as $fila) {
                        fputcsv($flujo, [
                            $catalogo['etiqueta'], $this->celda($fila->codigo), $this->celda($fila->nombre),
                            isset($catalogo['campo']) ? $fila->{$catalogo['campo']} : '',
                        ], ',', '"', '');
                    }
                }

                rewind($flujo);
                if (! Storage::disk('local')->put($archivos->exportacion($exportacion), $flujo)) {
                    throw new RuntimeException('No se pudo guardar la exportación.');
                }

                $exportacion->update(['estado' => 'lista', 'alcance_datos' => $alcance->firmaExportacion()]);
                $departamento = $membresia->cargo?->departamento;
                $this->auditar($auditoria, 'lista', ResultadoAuditoria::Exito, $departamento?->planta?->sede_id, $departamento?->id);
            } finally {
                fclose($flujo);
            }
        });
    }

    public function failed(?Throwable $error): void
    {
        DB::transaction(function () {
            Empresa::query()->lockForUpdate()->find($this->empresaId);
            $total = ExportacionEmpresa::query()->where('empresa_id', $this->empresaId)->where('user_id', $this->usuarioId)
                ->whereKey($this->exportacionId)->where('estado', 'pendiente')->update(['estado' => 'fallida']);
            if ($total) {
                $this->auditar(app(RegistroAuditoria::class), 'fallida', ResultadoAuditoria::Error);
            }
        });
    }

    private function auditar(RegistroAuditoria $auditoria, string $estado, ResultadoAuditoria $resultado, ?int $sede = null, ?int $departamento = null): void
    {
        $ambito = new ContextoAuditoria($this->empresaId, $this->usuarioId, $sede, $departamento, $this->correlacion ?? (string) Str::uuid(), 'cola');
        $auditoria->registrar($ambito, 'organizacion', AccionAuditoria::Exportacion, 'exportacion',
            $this->exportacionId, 'procesamiento', ['estado' => 'pendiente'], ['estado' => $estado], $resultado);
    }

    private function celda(string $valor): string
    {
        return preg_match('/^[\s\p{C}\x{FEFF}]*[=+@-]|^[\t\r\n]/u', $valor) ? "'".$valor : $valor;
    }
}
