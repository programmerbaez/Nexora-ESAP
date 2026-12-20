<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_almacenes', function (Blueprint $tabla) {
            $tabla->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $tabla->string('tipo', 12);
            $tabla->text('credenciales');
            $tabla->string('cuenta')->nullable()->unique();
            $tabla->text('cursor')->nullable();
            $tabla->text('exploracion')->nullable();
            $tabla->timestamp('siguiente_en')->nullable();
            $tabla->unsignedSmallInteger('fallos')->default(0);
            $tabla->primary(['empresa_id', 'tipo']);
        });
        Schema::create('documentos_almacenes_principales', function (Blueprint $tabla) {
            $tabla->foreignId('empresa_id')->primary()->constrained('empresas')->cascadeOnDelete();
            $tabla->string('tipo', 12);
        });
        Schema::create('documentos_hallazgos', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $tabla->string('tipo', 12);
            $tabla->string('clave', 64);
            $tabla->text('ruta');
            $tabla->string('estado', 32);
            $tabla->string('revision', 64)->nullable();
            $tabla->uuid('exploracion')->nullable();
            $tabla->string('origen', 12)->default('externo');
            $tabla->string('identidad', 32)->default('no_disponible');
            $tabla->string('autor_externo', 140)->nullable();
            $tabla->timestamp('updated_at');
            $tabla->unique(['empresa_id', 'tipo', 'clave']);
        });
        Schema::create('documentos_operaciones_almacen', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $tabla->unsignedBigInteger('usuario_id')->nullable();
            $tabla->string('tipo', 12);
            $tabla->string('operacion', 20);
            $tabla->string('resultado', 32);
            $tabla->text('ruta')->nullable();
            $tabla->string('identidad', 32)->nullable();
            $tabla->string('autor_externo', 140)->nullable();
            $tabla->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_operaciones_almacen');
        Schema::dropIfExists('documentos_hallazgos');
        Schema::dropIfExists('documentos_almacenes_principales');
        Schema::dropIfExists('documentos_almacenes');
    }
};
