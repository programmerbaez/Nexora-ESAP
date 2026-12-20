<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_lotes', function (Blueprint $table) {
            $table->string('estado_calidad', 20)->default('disponible');
        });
        Schema::create('prod_lineas', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'departamento_id', 'departamentos');
            $table->string('codigo', 40);
            $table->string('nombre', 160);
            $table->boolean('activa')->default(true);
            $table->unique(['empresa_id', 'codigo']);
        });
        Schema::create('prod_recetas', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'articulo_id', 'adm_articulos');
            $table->unsignedInteger('version');
            $table->bigInteger('cantidad');
            $table->unique(['empresa_id', 'articulo_id', 'version']);
        });
        Schema::create('prod_ingredientes', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'receta_id', 'prod_recetas');
            $this->ref($table, 'articulo_id', 'adm_articulos');
            $table->bigInteger('cantidad');
            $table->unique(['empresa_id', 'receta_id', 'articulo_id']);
        });
        Schema::create('prod_ordenes', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'receta_id', 'prod_recetas');
            $this->ref($table, 'linea_id', 'prod_lineas');
            $this->ref($table, 'almacen_id', 'inv_almacenes');
            $this->ref($table, 'colaborador_id', 'th_colaboradores', true);
            $this->ref($table, 'competencia_id', 'th_competencias', true);
            $this->ref($table, 'lote_id', 'inv_lotes', true);
            $table->uuid('clave');
            $table->string('inicio', 16);
            $table->string('fin', 16);
            $table->dateTime('inicio_utc');
            $table->dateTime('fin_utc');
            $table->dateTime('iniciada_en')->nullable();
            $table->dateTime('cerrada_en')->nullable();
            $table->string('estado', 24)->default('planificada');
            $table->bigInteger('cantidad');
            $table->bigInteger('buena')->nullable();
            $table->bigInteger('merma')->nullable();
            $table->uuid('clave_cierre')->nullable();
            $table->string('huella_cierre', 64)->nullable();
            $table->uuid('clave_reversion')->nullable();
            $table->string('motivo_reversion', 500)->nullable();
            $table->unique(['empresa_id', 'clave']);
            $table->unique(['empresa_id', 'clave_cierre']);
            $table->unique(['empresa_id', 'clave_reversion']);
            $table->unique(['empresa_id', 'lote_id']);
        });
        Schema::create('prod_movimientos', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'orden_id', 'prod_ordenes');
            $this->ref($table, 'movimiento_id', 'inv_movimientos');
            $this->ref($table, 'lote_id', 'inv_lotes');
            $table->string('tipo', 20);
            $table->unique(['empresa_id', 'movimiento_id']);
        });
        Schema::create('prod_paradas', function (Blueprint $table) {
            $this->base($table);
            $this->ref($table, 'orden_id', 'prod_ordenes');
            $table->uuid('clave');
            $table->unsignedInteger('minutos');
            $table->string('motivo', 500);
            $table->unique(['empresa_id', 'clave']);
        });
    }

    public function down(): void
    {
        if (DB::table('prod_movimientos')->exists()) {
            throw new RuntimeException('No se puede retirar P06 con movimientos de producción registrados.');
        }
        foreach (['prod_paradas', 'prod_movimientos', 'prod_ordenes', 'prod_ingredientes', 'prod_recetas', 'prod_lineas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        Schema::table('inv_lotes', fn (Blueprint $table) => $table->dropColumn('estado_calidad'));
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
};
