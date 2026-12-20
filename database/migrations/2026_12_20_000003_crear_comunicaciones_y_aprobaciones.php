<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('com_conversaciones', function (Blueprint $table) {
            $this->entidad($table);
            $table->string('tipo', 12);
            $table->string('titulo', 160)->nullable();
            $table->string('clave_directa', 80)->nullable();
            $table->unique(['empresa_id', 'clave_directa']);
            $this->persona($table, 'autor_id');
            $this->ambito($table);
            $table->timestamps();
        });
        Schema::create('com_miembros', function (Blueprint $table) {
            $table->foreignId('empresa_id');
            $this->referencia($table, 'conversacion_id', 'com_conversaciones');
            $this->persona($table, 'user_id');
            $table->unsignedBigInteger('ultimo_leido')->default(0);
            $table->primary(['empresa_id', 'conversacion_id', 'user_id']);
            $table->index(['empresa_id', 'user_id']);
        });
        Schema::create('com_mensajes', function (Blueprint $table) {
            $this->entidad($table);
            $this->referencia($table, 'conversacion_id', 'com_conversaciones');
            $this->persona($table, 'autor_id');
            $table->uuid('clave');
            $table->text('texto');
            $table->uuid('documento_id')->nullable();
            $table->foreign(['empresa_id', 'documento_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->unique(['empresa_id', 'autor_id', 'clave']);
            $table->index(['empresa_id', 'conversacion_id', 'id']);
            $table->timestamp('created_at');
        });
        Schema::create('com_anuncios', function (Blueprint $table) {
            $this->entidad($table);
            $this->persona($table, 'autor_id');
            $this->ambito($table);
            $table->string('titulo', 160);
            $table->text('texto');
            $table->string('prioridad', 12);
            $table->boolean('confirmar');
            $table->timestamp('created_at');
        });
        Schema::create('com_destinatarios', function (Blueprint $table) {
            $table->foreignId('empresa_id');
            $this->referencia($table, 'anuncio_id', 'com_anuncios');
            $this->persona($table, 'user_id');
            $table->timestamp('leido_en')->nullable();
            $table->primary(['empresa_id', 'anuncio_id', 'user_id']);
            $table->index(['empresa_id', 'user_id']);
        });
        Schema::create('apr_plantillas', function (Blueprint $table) {
            $this->entidad($table);
            $this->persona($table, 'autor_id');
            $table->string('nombre', 120);
            $table->unsignedInteger('version');
            $table->text('pasos');
            $table->timestamp('created_at');
            $table->unique(['empresa_id', 'nombre', 'version']);
        });
        Schema::create('apr_solicitudes', function (Blueprint $table) {
            $this->entidad($table);
            $this->referencia($table, 'plantilla_id', 'apr_plantillas');
            $this->persona($table, 'autor_id');
            $table->string('titulo', 160);
            $table->string('estado', 16);
            $table->unsignedInteger('paso');
            $table->timestamp('vence_en');
            $table->uuid('documento_id')->nullable();
            $table->unsignedInteger('documento_version')->nullable();
            $table->foreign(['empresa_id', 'documento_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->timestamps();
            $table->index(['empresa_id', 'estado', 'vence_en']);
        });
        Schema::create('apr_decisiones', function (Blueprint $table) {
            $this->entidad($table);
            $this->referencia($table, 'solicitud_id', 'apr_solicitudes');
            $this->persona($table, 'actor_id');
            $table->unsignedInteger('paso');
            $table->string('decision', 12);
            $table->text('motivo');
            $table->timestamp('created_at');
            $table->unique(['empresa_id', 'solicitud_id', 'paso']);
        });
        Schema::create('com_outbox', function (Blueprint $table) {
            $this->entidad($table);
            $this->persona($table, 'user_id');
            $table->string('tipo', 16);
            $table->unsignedBigInteger('recurso_id');
            $table->string('clave', 100);
            $table->timestamp('procesado_en')->nullable();
            $table->timestamp('created_at');
            $table->unique(['empresa_id', 'user_id', 'clave']);
            $table->index(['empresa_id', 'procesado_en', 'id']);
        });
        Schema::create('com_notificaciones', function (Blueprint $table) {
            $this->entidad($table);
            $this->persona($table, 'user_id');
            $this->referencia($table, 'evento_id', 'com_outbox');
            $table->string('tipo', 16);
            $table->unsignedBigInteger('recurso_id');
            $table->timestamp('leido_en')->nullable();
            $table->timestamp('created_at');
            $table->unique(['empresa_id', 'evento_id']);
            $table->index(['empresa_id', 'user_id', 'id']);
        });
        Schema::create('com_preferencias', function (Blueprint $table) {
            $table->foreignId('empresa_id');
            $this->persona($table, 'user_id');
            $table->text('silenciados');
            $table->primary(['empresa_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['com_preferencias', 'com_notificaciones', 'com_outbox', 'apr_decisiones', 'apr_solicitudes', 'apr_plantillas', 'com_destinatarios', 'com_anuncios', 'com_mensajes', 'com_miembros', 'com_conversaciones'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    private function entidad(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
        $table->unique(['empresa_id', 'id']);
    }

    private function persona(Blueprint $table, string $campo): void
    {
        $table->foreignId($campo);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
    }

    private function referencia(Blueprint $table, string $campo, string $destino): void
    {
        $table->foreignId($campo);
        $table->foreign(['empresa_id', $campo])->references(['empresa_id', 'id'])->on($destino)->restrictOnDelete();
    }

    private function ambito(Blueprint $table): void
    {
        $table->foreignId('sede_id')->nullable();
        $table->foreignId('departamento_id')->nullable();
        $table->foreign(['empresa_id', 'sede_id'])->references(['empresa_id', 'id'])->on('sedes')->restrictOnDelete();
        $table->foreign(['empresa_id', 'departamento_id'])->references(['empresa_id', 'id'])->on('departamentos')->restrictOnDelete();
    }
};
