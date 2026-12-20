<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_cuotas', function (Blueprint $table) {
            $table->foreignId('empresa_id')->primary()->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('limite');
        });
        Schema::create('documentos_blobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->char('sha256', 64);
            $table->unsignedBigInteger('bytes');
            $table->string('mime', 100);
            $table->enum('estado', ['limpio', 'cuarentena', 'rechazado']);
            $table->unique(['empresa_id', 'id']);
            $table->unique(['empresa_id', 'sha256']);
        });
        Schema::create('documentos_nodos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->uuid('padre_id')->nullable();
            $table->uuid('blob_id')->nullable();
            $table->string('nombre', 180);
            $table->string('nombre_clave', 180);
            $table->text('descripcion')->nullable();
            $table->text('etiquetas')->nullable();
            $table->foreignId('creador_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('eliminado_en')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'id']);
            $table->foreign(['empresa_id', 'padre_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'blob_id'])->references(['empresa_id', 'id'])->on('documentos_blobs')->restrictOnDelete();
            $table->index(['empresa_id', 'padre_id', 'eliminado_en'], 'documentos_arbol');
            $table->index(['empresa_id', 'blob_id']);
        });
        DB::statement('CREATE UNIQUE INDEX documentos_nombre_raiz ON documentos_nodos (empresa_id, nombre_clave) WHERE padre_id IS NULL AND eliminado_en IS NULL');
        DB::statement('CREATE UNIQUE INDEX documentos_nombre_carpeta ON documentos_nodos (empresa_id, padre_id, nombre_clave) WHERE padre_id IS NOT NULL AND eliminado_en IS NULL');

        foreach (['documentos_permisos', 'documentos_personales'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table) use ($tabla) {
                $table->foreignId('empresa_id');
                $table->uuid('nodo_id');
                $table->foreignId('user_id');
                $table->primary(['empresa_id', 'nodo_id', 'user_id']);
                $table->foreign(['empresa_id', 'nodo_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->cascadeOnDelete();
                $table->foreign(['empresa_id', 'user_id'])->references(['empresa_id', 'user_id'])->on('membresias')->restrictOnDelete();
                $table->index(['empresa_id', 'user_id']);
                if ($tabla === 'documentos_permisos') {
                    $table->enum('nivel', ['lectura', 'edicion', 'ninguno']);
                } else {
                    $table->boolean('favorito')->default(false);
                    $table->timestamp('accedido_en')->nullable();
                }
            });
        }

        Schema::create('documentos_vinculos', function (Blueprint $table) {
            $table->foreignId('empresa_id');
            $table->uuid('nodo_id');
            $table->string('modulo', 40);
            $table->string('recurso_id', 64);
            $table->primary(['empresa_id', 'nodo_id', 'modulo', 'recurso_id'], 'documentos_vinculos_pk');
            $table->foreign(['empresa_id', 'nodo_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->restrictOnDelete();
            $table->index(['empresa_id', 'modulo', 'recurso_id']);
        });
    }

    public function down(): void
    {
        foreach (['documentos_vinculos', 'documentos_personales', 'documentos_permisos', 'documentos_nodos', 'documentos_blobs', 'documentos_cuotas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
