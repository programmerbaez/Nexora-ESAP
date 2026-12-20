<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_blobs', function (Blueprint $table) {
            $table->timestamp('escaneo_reintentar_en')->nullable();
            $table->index(['estado', 'escaneo_reintentar_en'], 'documentos_escaneo_pendientes');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION impedir_edicion_version_documental() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'Las versiones documentales son inmutables';
                END;
                $$ LANGUAGE plpgsql;
                CREATE TRIGGER proteger_version_documental BEFORE UPDATE ON documentos_versiones
                FOR EACH ROW EXECUTE FUNCTION impedir_edicion_version_documental();
                SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER proteger_version_documental BEFORE UPDATE ON documentos_versiones
                BEGIN SELECT RAISE(ABORT, 'Las versiones documentales son inmutables'); END;
                CREATE TRIGGER impedir_reemplazo_version_documental BEFORE INSERT ON documentos_versiones
                WHEN EXISTS (SELECT 1 FROM documentos_versiones WHERE empresa_id = NEW.empresa_id AND nodo_id = NEW.nodo_id AND numero = NEW.numero)
                BEGIN SELECT RAISE(ABORT, 'Las versiones documentales son inmutables'); END;
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS proteger_version_documental ON documentos_versiones; DROP FUNCTION IF EXISTS impedir_edicion_version_documental();');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS proteger_version_documental; DROP TRIGGER IF EXISTS impedir_reemplazo_version_documental;');
        }

        Schema::table('documentos_blobs', function (Blueprint $table) {
            $table->dropIndex('documentos_escaneo_pendientes');
            $table->dropColumn('escaneo_reintentar_en');
        });
    }
};
