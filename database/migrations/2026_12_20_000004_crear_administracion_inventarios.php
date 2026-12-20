<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['adm_proveedores', 'adm_unidades', 'adm_articulos', 'inv_almacenes'] as $nombre) {
            Schema::create($nombre, function (Blueprint $table) use ($nombre) {
                $this->base($table);
                $table->string('codigo', 40);
                $table->string('nombre', 160);
                $table->boolean('activo')->default(true);
                $table->unique(['empresa_id', 'codigo']);
                if ($nombre === 'adm_proveedores') {
                    $table->string('identificacion', 40);
                    $table->unique(['empresa_id', 'identificacion']);
                }
                if ($nombre === 'adm_unidades') {
                    $table->unsignedTinyInteger('decimales');
                }
                if ($nombre === 'adm_articulos') {
                    $this->referencia($table, 'unidad_id', 'adm_unidades');
                    $table->enum('tipo', ['insumo', 'producto', 'repuesto']);
                }
                if ($nombre === 'inv_almacenes') {
                    $this->referencia($table, 'departamento_id', 'departamentos');
                }
            });
        }

        Schema::create('inv_lotes', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'articulo_id', 'adm_articulos');
            $table->string('codigo', 80);
            $table->date('vence_en')->nullable();
            $table->unique(['empresa_id', 'articulo_id', 'codigo']);
        });
        Schema::create('inv_existencias', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'almacen_id', 'inv_almacenes');
            $this->referencia($table, 'lote_id', 'inv_lotes');
            $table->bigInteger('cantidad')->default(0);
            $table->bigInteger('reservada')->default(0);
            $table->unique(['empresa_id', 'almacen_id', 'lote_id']);
        });
        Schema::create('compras_solicitudes', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'articulo_id', 'adm_articulos');
            $this->referencia($table, 'almacen_id', 'inv_almacenes');
            $this->referencia($table, 'proveedor_id', 'adm_proveedores', true);
            $this->referencia($table, 'centro_costo_id', 'centros_costos', true);
            $table->foreignId('autor_id');
            $table->foreign(['empresa_id', 'autor_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->foreignId('decisor_id')->nullable();
            $table->foreign(['empresa_id', 'decisor_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->uuid('clave');
            $table->enum('tipo', ['compra', 'insumo']);
            $table->enum('estado', ['pendiente', 'aprobada', 'rechazada', 'recibida', 'entregada', 'revertida']);
            $table->bigInteger('cantidad');
            $table->string('motivo', 500);
            $table->string('motivo_decision', 500)->nullable();
            $table->uuid('documento_id')->nullable();
            $table->foreign(['empresa_id', 'documento_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->unique(['empresa_id', 'clave']);
        });
        Schema::create('inv_movimientos', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'existencia_id', 'inv_existencias');
            $this->referencia($table, 'solicitud_id', 'compras_solicitudes', true);
            $table->foreignId('actor_id');
            $table->foreign(['empresa_id', 'actor_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->uuid('clave');
            $table->string('tipo', 24);
            $table->bigInteger('cantidad');
            $table->bigInteger('delta');
            $table->bigInteger('delta_reserva');
            $table->bigInteger('saldo');
            $table->bigInteger('saldo_reserva');
            $table->string('motivo', 500);
            $table->unsignedBigInteger('referencia_id')->nullable();
            $table->foreign(['empresa_id', 'referencia_id'])->references(['empresa_id', 'id'])->on('inv_movimientos')->restrictOnDelete();
            $table->unique(['empresa_id', 'clave']);
            $table->index(['empresa_id', 'existencia_id', 'id']);
            $table->index(['empresa_id', 'referencia_id']);
        });
    }

    public function down(): void
    {
        foreach (['inv_movimientos', 'compras_solicitudes', 'inv_existencias', 'inv_lotes', 'inv_almacenes', 'adm_articulos', 'adm_unidades', 'adm_proveedores'] as $nombre) {
            Schema::dropIfExists($nombre);
        }
    }

    private function base(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
        $table->timestamps();
        $table->unique(['empresa_id', 'id']);
    }

    private function referencia(Blueprint $table, string $campo, string $destino, bool $nullable = false): void
    {
        $table->foreignId($campo)->nullable($nullable);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'id'])->on($destino)->restrictOnDelete();
        $table->index(['empresa_id', $campo]);
    }
};
