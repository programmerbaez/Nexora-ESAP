<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('th_colaboradores', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'cargo_id', 'cargos');
            $table->foreignId('user_id')->nullable();
            $table->foreign(['empresa_id', 'user_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->string('codigo', 40);
            $table->string('nombre', 160);
            $table->date('alta_en');
            $table->timestamp('baja_en')->nullable();
            $table->unique(['empresa_id', 'codigo']);
            $table->unique(['empresa_id', 'user_id']);
        });
        Schema::create('th_asignaciones', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'colaborador_id', 'th_colaboradores');
            $this->referencia($table, 'cargo_id', 'cargos');
            $table->timestamp('inicio');
            $table->timestamp('fin')->nullable();
        });
        Schema::create('th_turnos', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'colaborador_id', 'th_colaboradores');
            $this->referencia($table, 'cargo_id', 'cargos');
            $table->timestamp('inicio');
            $table->timestamp('fin');
            $table->timestamp('cancelado_en')->nullable();
            $table->index(['empresa_id', 'colaborador_id', 'inicio', 'fin']);
        });
        Schema::create('th_ausencias', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'colaborador_id', 'th_colaboradores');
            $table->foreignId('solicitante_id');
            $table->foreign(['empresa_id', 'solicitante_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->foreignId('decisor_id')->nullable();
            $table->foreign(['empresa_id', 'decisor_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
            $table->timestamp('inicio');
            $table->timestamp('fin');
            $table->enum('estado', ['pendiente', 'aprobada', 'rechazada', 'cancelada']);
            $table->uuid('clave');
            $table->text('motivo_decision')->nullable();
            $table->unique(['empresa_id', 'clave']);
            $table->index(['empresa_id', 'colaborador_id', 'inicio', 'fin']);
        });
        Schema::create('th_competencias', function (Blueprint $table) {
            $this->base($table);
            $table->string('codigo', 40);
            $table->string('nombre', 160);
            $table->boolean('activa')->default(true);
            $table->unique(['empresa_id', 'codigo']);
        });
        Schema::create('th_formaciones', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'colaborador_id', 'th_colaboradores');
            $this->referencia($table, 'competencia_id', 'th_competencias');
            $table->date('obtenida_en');
            $table->date('vence_en')->nullable();
            $table->timestamp('revocada_en')->nullable();
            $table->unique(['empresa_id', 'colaborador_id', 'competencia_id', 'obtenida_en']);
            $table->index(['empresa_id', 'vence_en']);
        });
        Schema::create('th_expedientes', function (Blueprint $table) {
            $this->base($table);
            $this->referencia($table, 'colaborador_id', 'th_colaboradores');
            $table->uuid('documento_id');
            $table->foreign(['empresa_id', 'documento_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->unique(['empresa_id', 'documento_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('th_expedientes')->exists()) {
            throw new RuntimeException('No se puede revertir esta migración con expedientes restringidos.');
        }
        foreach (['th_expedientes', 'th_formaciones', 'th_competencias', 'th_ausencias', 'th_turnos', 'th_asignaciones', 'th_colaboradores'] as $tabla) {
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

    private function referencia(Blueprint $table, string $campo, string $tabla): void
    {
        $table->foreignId($campo);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'id'])->on($tabla)->restrictOnDelete();
        $table->index(['empresa_id', $campo]);
    }
};
