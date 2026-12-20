<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 160);
            $table->string('razon_social', 160);
            $table->string('identificacion_tributaria', 40);
            $table->string('pais', 2);
            $table->string('moneda', 3);
            $table->string('zona_horaria', 64);
            $table->string('idioma', 8);
            $table->string('correo_institucional')->nullable();
            $table->string('logo')->nullable();
            $table->json('configuracion_documental');
            $table->timestamps();
            $table->unique(['pais', 'identificacion_tributaria']);
        });

        Schema::create('membresias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('rol', ['administrador', 'integrante']);
            $table->timestamp('revocada_en')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'user_id']);
            $table->index(['user_id', 'revocada_en']);
        });

        Schema::create('modulos_empresa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('clave', 40);
            $table->unique(['empresa_id', 'clave']);
        });

        foreach (['sedes', 'plantas', 'departamentos', 'centros_costos', 'cargos'] as $entidad) {
            Schema::create($entidad, function (Blueprint $table) use ($entidad) {
                $table->id();
                $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
                $table->string('codigo', 24);
                $table->string('nombre', 120);
                $table->timestamps();
                $table->unique(['empresa_id', 'codigo']);
                $table->unique(['empresa_id', 'id']);

                if ($entidad === 'sedes') {
                    $table->string('ciudad', 100);
                    $table->string('direccion', 180)->nullable();
                }
                if ($entidad === 'plantas') {
                    $this->referencia($table, 'sede_id', 'sedes');
                }
                if ($entidad === 'departamentos') {
                    $this->referencia($table, 'planta_id', 'plantas');
                }
                if (in_array($entidad, ['centros_costos', 'cargos'], true)) {
                    $this->referencia($table, 'departamento_id', 'departamentos');
                }
            });
        }

        Schema::create('exportaciones_empresa', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('user_id');
            $table->enum('estado', ['pendiente', 'lista', 'rechazada', 'fallida'])->default('pendiente');
            $table->timestamps();
            $table->foreign(['empresa_id', 'user_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->index(['empresa_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['exportaciones_empresa', 'cargos', 'centros_costos', 'departamentos', 'plantas', 'sedes', 'modulos_empresa', 'membresias', 'empresas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    private function referencia(Blueprint $table, string $campo, string $destino): void
    {
        $table->foreignId($campo);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'id'])->on($destino)->restrictOnDelete();
        $table->index(['empresa_id', $campo]);
    }
};
