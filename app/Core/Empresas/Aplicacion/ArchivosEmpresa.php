<?php

namespace App\Core\Empresas\Aplicacion;

use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Modelos\ExportacionEmpresa;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class ArchivosEmpresa
{
    public function guardarLogo(Empresa $empresa, UploadedFile $archivo, ?Closure $registrar = null): void
    {
        $ruta = $archivo->store("empresas/{$empresa->id}/identidad", 'local');
        abort_if($ruta === false, 500, 'No se pudo guardar el logotipo.');
        $anterior = $empresa->logo;

        try {
            $empresa->forceFill(['logo' => basename($ruta)])->save();
            $registrar?->__invoke();
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($ruta);
            throw $error;
        }

        if ($anterior) {
            DB::afterCommit(fn () => Storage::disk('local')->delete("empresas/{$empresa->id}/identidad/{$anterior}"));
        }
    }

    public function logo(Empresa $empresa): ?string
    {
        return $empresa->logo ? "empresas/{$empresa->id}/identidad/{$empresa->logo}" : null;
    }

    public function exportacion(ExportacionEmpresa $exportacion): string
    {
        return "empresas/{$exportacion->empresa_id}/exportaciones/{$exportacion->id}.csv";
    }
}
