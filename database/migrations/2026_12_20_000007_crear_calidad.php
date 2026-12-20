<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_especificaciones', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'articulo_id', 'adm_articulos');
            $table->unsignedInteger('version');
            $table->text('parametros');
            $table->unique(['empresa_id', 'articulo_id', 'version']);
        });
        Schema::create('cal_planes', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'especificacion_id', 'cal_especificaciones');
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('muestras');
            $table->unique(['empresa_id', 'especificacion_id', 'version']);
        });
        Schema::create('cal_inspecciones', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'plan_id', 'cal_planes');
            $this->ref($table, 'lote_id', 'inv_lotes');
            $this->ref($table, 'orden_id', 'prod_ordenes', true);
            $table->string('estado', 24)->default('abierta');
            $table->uuid('clave');
            $table->unique(['empresa_id', 'clave']);
            $table->index(['empresa_id', 'lote_id', 'id']);
        });
        Schema::create('cal_muestras', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'inspeccion_id', 'cal_inspecciones');
            $this->persona($table, 'actor_id');
            $table->unsignedSmallInteger('numero');
            $table->text('resultados');
            $table->boolean('conforme');
            $table->unique(['empresa_id', 'inspeccion_id', 'numero']);
        });
        Schema::create('cal_decisiones', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'inspeccion_id', 'cal_inspecciones');
            $this->persona($table, 'actor_id');
            $table->string('decision', 20);
            $table->string('motivo', 500);
            $table->uuid('documento_id');
            $table->unsignedInteger('documento_version');
            $table->foreign(['empresa_id', 'documento_id', 'documento_version'], 'cal_decision_evidencia_fk')->references(['empresa_id', 'nodo_id', 'numero'])->on('documentos_versiones')->restrictOnDelete();
            $table->unique(['empresa_id', 'inspeccion_id']);
        });
        Schema::create('cal_no_conformidades', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'inspeccion_id', 'cal_inspecciones');
            $table->string('estado', 24)->default('abierta');
            $this->persona($table, 'responsable_id', true);
            $this->persona($table, 'verificador_id', true);
            $table->string('causa', 500)->nullable();
            $table->string('acciones', 1000)->nullable();
            $table->date('vence_en')->nullable();
            $table->timestamp('ejecutada_en')->nullable();
            $table->timestamp('verificada_en')->nullable();
            $table->string('verificacion', 500)->nullable();
            $table->timestamp('cerrada_en')->nullable();
            $table->unique(['empresa_id', 'inspeccion_id']);
        });
        Schema::create('cal_capa_eventos', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'no_conformidad_id', 'cal_no_conformidades');
            $this->persona($table, 'actor_id');
            $table->string('evento', 24);
            $table->text('datos');
        });
    }

    public function down(): void
    {
        if (DB::table('cal_inspecciones')->exists()) {
            throw new RuntimeException('No se puede retirar Calidad con inspecciones registradas.');
        }
        foreach (['cal_capa_eventos', 'cal_no_conformidades', 'cal_decisiones', 'cal_muestras', 'cal_inspecciones', 'cal_planes', 'cal_especificaciones'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    private function base(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
        $table->timestamps();
        $table->unique(['empresa_id', 'id']);
    }

    private function ref(Blueprint $table, string $campo, string $destino, bool $nullable = false): void
    {
        $table->foreignId($campo)->nullable($nullable);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'id'])->on($destino)->restrictOnDelete();
        $table->index(['empresa_id', $campo]);
    }

    private function persona(Blueprint $table, string $campo, bool $nullable = false): void
    {
        $table->foreignId($campo)->nullable($nullable);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
    }
};
