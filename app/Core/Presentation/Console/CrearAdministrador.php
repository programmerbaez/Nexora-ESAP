<?php

namespace App\Core\Presentation\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class CrearAdministrador extends Command
{
    protected $signature = 'nexora:administrador {--instalacion : Ofrece configurar el administrador durante la instalación}';

    protected $description = 'Configura el primer administrador con una contraseña elegida por el operador';

    public function handle(): int
    {
        if (User::query()->where('es_administrador', true)->exists()) {
            $this->info('La instalación ya tiene un administrador.');

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive()) {
            $this->warn('Ejecuta php artisan nexora:administrador en una terminal interactiva.');

            return $this->option('instalacion') ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('instalacion') && ! $this->confirm('¿Configurar ahora el primer administrador?', true)) {
            $this->line('Puedes ejecutar php artisan nexora:administrador más adelante.');

            return self::SUCCESS;
        }

        $datos = [
            'name' => trim((string) $this->ask('Nombre del administrador')),
            'email' => mb_strtolower(trim((string) $this->ask('Correo del administrador'))),
            'password' => $this->secret('Contraseña (mínimo 12 caracteres)', false),
            'password_confirmation' => $this->secret('Repite la contraseña', false),
        ];
        $validador = Validator::make($datos, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);
        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $mensaje) {
                $this->error($mensaje);
            }

            return self::FAILURE;
        }

        try {
            (new User)->forceFill([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'es_administrador' => true,
                'puesto_inicial' => 1,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('La configuración cambió durante el asistente. Verifica si ya existe un administrador y vuelve a ejecutar el comando.');

            return self::FAILURE;
        }

        $this->info('Administrador creado. Inicia sesión y verifica su dirección de correo.');

        return self::SUCCESS;
    }
}
