<?php

namespace App\Core\Presentation\Console;

use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Database\Seeders\EmpresaAlimentariaSeeder;
use Database\Seeders\OrganizacionAlimentariaSeeder;
use Illuminate\Console\Command;

final class EmpresaDemo extends Command
{
    protected $signature = 'nexora:empresa-demo';

    protected $description = 'Crea la empresa ficticia y la vincula a un administrador existente de la instalación local';

    public function handle(): int
    {
        if (! app()->environment('local') || ! $this->input->isInteractive()) {
            $this->error('Ejecuta el comando de demostración en una consola interactiva del entorno local.');

            return self::FAILURE;
        }

        $correo = mb_strtolower(trim((string) $this->ask('Correo del administrador local verificado')));
        $usuario = User::where('email', $correo)->where('es_administrador', true)->whereNotNull('email_verified_at')->first();
        if (! $usuario) {
            $this->error('Indica una cuenta de administración existente y verificada.');

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => OrganizacionAlimentariaSeeder::class]);
        $empresa = Empresa::where('pais', 'CO')->where('identificacion_tributaria', EmpresaAlimentariaSeeder::IDENTIFICACION)->sole();
        $empresa->membresias()->updateOrCreate(['user_id' => $usuario->id], ['rol' => 'administrador', 'revocada_en' => null]);
        $this->info('Empresa ficticia disponible en el selector de empresas.');

        return self::SUCCESS;
    }
}
