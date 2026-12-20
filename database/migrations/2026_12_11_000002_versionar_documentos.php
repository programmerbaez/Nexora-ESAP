<?php

use App\Modules\Documentos\Aplicacion\HistorialDocumental;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_nodos', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0);
            $table->text('control')->nullable();
        });
        Schema::create('documentos_versiones', function (Blueprint $table) {
            $table->foreignId('empresa_id');
            $table->uuid('nodo_id');
            $table->unsignedInteger('numero');
            $table->uuid('blob_id');
            $table->char('sha256', 64);
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('fecha');
            $table->text('cambio');
            $table->text('datos');
            $table->primary(['empresa_id', 'nodo_id', 'numero']);
            $table->foreign(['empresa_id', 'nodo_id'])->references(['empresa_id', 'id'])->on('documentos_nodos')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'blob_id'])->references(['empresa_id', 'id'])->on('documentos_blobs')->restrictOnDelete();
            $table->index(['empresa_id', 'blob_id']);
        });
        foreach (DB::table('documentos_nodos')->whereNotNull('blob_id')->lazyById() as $nodo) {
            HistorialDocumental::guardar($nodo, $nodo->creador_id, 'Registro inicial migrado (autor original)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_versiones');
        Schema::table('documentos_nodos', fn (Blueprint $table) => $table->dropColumn(['version', 'control']));
    }
};
