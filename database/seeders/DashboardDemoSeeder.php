<?php

namespace Database\Seeders;

use App\Core\Empresas\Modelos\Empresa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class DashboardDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OrganizacionAlimentariaSeeder::class);

        DB::transaction(function () {
            $empresa = Empresa::where('pais', 'CO')->where('identificacion_tributaria', EmpresaAlimentariaSeeder::IDENTIFICACION)->lockForUpdate()->sole();
            $empresa->forceFill(['es_demostracion' => true])->save();
            $calidad = $empresa->departamentos()->where('codigo', 'CAL-DEMO')->value('id');
            $operaciones = $empresa->departamentos()->where('codigo', 'OPS-DEMO')->value('id');
            $registros = [
                ['tareas', $calidad, 'Revisar lista de verificación', 'Control inicial de un lote ficticio.'],
                ['aprobaciones', $calidad, 'Validar muestra de control', 'Solicitud ficticia del equipo de calidad.'],
                ['actividad', $operaciones, 'Preparación de turno', 'Actividad ficticia de la planta de empaque.'],
                ['calendario', $calidad, 'Revisión de calidad', 'Evento ficticio en planta.', now()->addDay()->toDateString()],
                ['calendario', $operaciones, 'Reunión de empaque', 'Evento ficticio de planificación.', now()->addDays(3)->toDateString()],
                ['comunicados', null, 'Bienvenida a la demostración', 'Los registros de esta empresa son ficticios.'],
                ['documentos', $calidad, 'Formato de inspección de ejemplo', 'Referencia ilustrativa sin archivo adjunto.'],
                ['alertas', $operaciones, 'Verificar insumos del turno', 'Aviso ficticio de operaciones.'],
                ['notificaciones', null, 'Demostración disponible', 'Explora el panel con datos ficticios.'],
                ['mensajes', $calidad, 'Mensaje del equipo de calidad', 'Conversación ficticia de ejemplo.'],
            ];
            foreach ($registros as $indice => $registro) {
                [$tipo, $departamento, $titulo, $detalle] = $registro;
                if ($departamento === null && $tipo !== 'comunicados' && $tipo !== 'notificaciones') {
                    continue;
                }
                DB::table('eventos_dashboard_demo')->insertOrIgnore([
                    'empresa_id' => $empresa->id, 'departamento_id' => $departamento, 'clave' => 'demo-'.($indice + 1),
                    'tipo' => $tipo, 'titulo' => $titulo, 'detalle' => $detalle, 'fecha' => $registro[4] ?? null,
                ]);
            }
        });
    }
}
