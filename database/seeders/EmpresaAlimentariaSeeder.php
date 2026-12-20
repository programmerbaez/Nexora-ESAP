<?php

namespace Database\Seeders;

use App\Core\Empresas\Aplicacion\IncorporarEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EmpresaAlimentariaSeeder extends Seeder
{
    public const IDENTIFICACION = 'DEMOALIMENTOS001';

    public function run(IncorporarEmpresa $incorporar): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('El seeder de la empresa ficticia solo se puede ejecutar en local o en pruebas.');
        }

        DB::transaction(function () use ($incorporar) {
            if (Empresa::where('pais', 'CO')->where('identificacion_tributaria', self::IDENTIFICACION)->exists()) {
                return;
            }

            $incorporar->ejecutar([
                'empresa' => [
                    'nombre' => 'Alimentos Río Claro · Empresa ficticia',
                    'razon_social' => 'Alimentos Río Claro de Demostración',
                    'identificacion_tributaria' => self::IDENTIFICACION,
                    'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
                ],
                'sedes' => [[
                    'codigo' => 'SEDE-DEMO', 'nombre' => 'Sede Industrial Ficticia', 'ciudad' => 'Localidad de Demostración',
                    'plantas' => [
                        ['codigo' => 'PROCESO-DEMO', 'nombre' => 'Planta de Procesamiento de Ejemplo'],
                        ['codigo' => 'EMPAQUE-DEMO', 'nombre' => 'Planta de Empaque de Ejemplo'],
                    ],
                ]],
                'departamentos' => [
                    ['codigo' => 'CAL-DEMO', 'nombre' => 'Calidad de Demostración', 'planta_codigo' => 'PROCESO-DEMO'],
                    ['codigo' => 'OPS-DEMO', 'nombre' => 'Operaciones de Demostración', 'planta_codigo' => 'EMPAQUE-DEMO'],
                ],
                'modulos' => ['administracion', 'produccion', 'calidad'],
                'documentos' => ['prefijo' => 'DEM', 'retencion_dias' => 365, 'carpetas' => ['Políticas de ejemplo', 'Registros de ejemplo']],
            ], null);
        });
    }
}
