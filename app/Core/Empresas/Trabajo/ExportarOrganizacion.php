<?php

namespace App\Core\Empresas\Trabajo;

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
use RuntimeException;
use Throwable;

final class ExportarOrganizacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $empresaId, public readonly int $usuarioId, public readonly string $exportacionId) {}

    public function handle(ContextoEmpresa $contexto, ArchivosEmpresa $archivos): void
    {
        DB::transaction(function () use ($contexto, $archivos) {
            $empresa = Empresa::query()->lockForUpdate()->find($this->empresaId);
            $exportacion = $empresa?->exportaciones()->where('user_id', $this->usuarioId)->find($this->exportacionId);
            if (! $exportacion || $exportacion->estado !== 'pendiente') {
                return;
            }

            $usuario = User::find($this->usuarioId);
            $membresia = $usuario ? $contexto->membresia($usuario, $this->empresaId) : null;
            if (! $membresia) {
                $exportacion->update(['estado' => 'rechazada']);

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
            } finally {
                fclose($flujo);
            }
        });
    }

    public function failed(?Throwable $error): void
    {
        ExportacionEmpresa::query()->where('empresa_id', $this->empresaId)->where('user_id', $this->usuarioId)
            ->whereKey($this->exportacionId)->where('estado', 'pendiente')->update(['estado' => 'fallida']);
    }

    private function celda(string $valor): string
    {
        return preg_match('/^[\s\p{C}\x{FEFF}]*[=+@-]|^[\t\r\n]/u', $valor) ? "'".$valor : $valor;
    }
}
