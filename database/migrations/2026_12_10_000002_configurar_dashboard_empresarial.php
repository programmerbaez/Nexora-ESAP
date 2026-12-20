<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('es_demostracion')->default(false);
        });
        Schema::table('membresias', function (Blueprint $table) {
            $table->unsignedBigInteger('cargo_id')->nullable();
            $table->json('preferencias_dashboard')->nullable();
            $table->foreign(['empresa_id', 'cargo_id'])->references(['empresa_id', 'id'])->on('cargos')->restrictOnDelete();
            $table->index(['empresa_id', 'cargo_id']);
        });
        Schema::table('cargos', fn (Blueprint $table) => $table->boolean('dashboard_aprueba')->default(false));
        Schema::table('exportaciones_empresa', fn (Blueprint $table) => $table->string('alcance_datos', 100)->nullable());
        Schema::create('eventos_dashboard_demo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('departamento_id')->nullable();
            $table->string('clave', 45);
            $table->string('tipo', 30);
            $table->string('titulo', 150);
            $table->string('detalle', 250);
            $table->date('fecha')->nullable();
            $table->unique(['empresa_id', 'clave']);
            $table->index(['empresa_id', 'departamento_id', 'tipo']);
            $table->foreign(['empresa_id', 'departamento_id'])->references(['empresa_id', 'id'])->on('departamentos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_dashboard_demo');
        Schema::table('exportaciones_empresa', fn (Blueprint $table) => $table->dropColumn('alcance_datos'));
        Schema::table('cargos', fn (Blueprint $table) => $table->dropColumn('dashboard_aprueba'));
        Schema::table('membresias', function (Blueprint $table) {
            $table->dropForeign(['empresa_id', 'cargo_id']);
            $table->dropIndex(['empresa_id', 'cargo_id']);
            $table->dropColumn(['cargo_id', 'preferencias_dashboard']);
        });
        Schema::table('empresas', fn (Blueprint $table) => $table->dropColumn('es_demostracion'));
    }
};
