<?php

namespace Database\Seeders;

use App\Core\Empresas\Modelos\Empresa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class OrganizacionAlimentariaSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(EmpresaAlimentariaSeeder::class);

        DB::transaction(function () {
            $empresa = Empresa::where('pais', 'CO')->where('identificacion_tributaria', EmpresaAlimentariaSeeder::IDENTIFICACION)
                ->lockForUpdate()->firstOrFail();
            $departamento = $empresa->departamentos()->where('codigo', 'CAL-DEMO')->firstOrFail();
            $empresa->centrosCostos()->firstOrCreate(['codigo' => 'CC-DEMO'], [
                'departamento_id' => $departamento->id,
                'nombre' => 'Control de calidad de ejemplo',
            ]);
            $empresa->cargos()->firstOrCreate(['codigo' => 'ANALISTA-DEMO'], [
                'departamento_id' => $departamento->id,
                'nombre' => 'Analista de control de calidad de ejemplo',
            ]);
        });
    }
}
