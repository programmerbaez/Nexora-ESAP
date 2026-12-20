<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria_politicas', function (Blueprint $table) {
            $table->foreignId('empresa_id')->primary()->constrained('empresas')->restrictOnDelete();
            $table->unsignedSmallInteger('dias');
        });
        Schema::create('auditoria_cabeceras', function (Blueprint $table) {
            $table->foreignId('empresa_id')->primary()->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('secuencia');
            $table->char('huella', 64);
            $table->char('sello', 64);
        });
        Schema::create('auditoria_cortes', function (Blueprint $table) {
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('secuencia');
            $table->char('huella', 64);
            $table->char('sello', 64);
            $table->string('fecha_hora', 26);
            $table->char('corte_previo', 64);
            $table->primary(['empresa_id', 'secuencia']);
        });
        Schema::create('auditoria_eventos', function (Blueprint $table) {
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger('secuencia');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->unsignedBigInteger('sede_id')->nullable();
            $table->unsignedBigInteger('departamento_id')->nullable();
            $table->string('fecha_hora', 26);
            $table->string('retener_hasta', 26);
            $table->string('modulo', 40);
            $table->string('accion', 28);
            $table->string('entidad', 40);
            $table->string('recurso_id', 64);
            $table->uuid('correlacion');
            $table->string('resultado', 12);
            $table->string('motivo', 40)->nullable();
            $table->text('datos');
            $table->char('huella_previa', 64);
            $table->char('huella', 64);
            $table->primary(['empresa_id', 'secuencia']);
            $table->index(['empresa_id', 'entidad', 'recurso_id', 'secuencia'], 'auditoria_historia');
            $table->index(['empresa_id', 'fecha_hora']);
            $table->index(['empresa_id', 'usuario_id', 'fecha_hora'], 'auditoria_usuario');
            $table->index(['empresa_id', 'departamento_id', 'fecha_hora'], 'auditoria_departamento');
            $table->index(['empresa_id', 'accion', 'fecha_hora'], 'auditoria_accion');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION nexora_proteger_auditoria() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' AND TG_TABLE_NAME = 'auditoria_eventos' THEN
                        IF OLD.retener_hasta <= to_char(timezone('UTC', CURRENT_TIMESTAMP), 'YYYY-MM-DD HH24:MI:SS.US')
                           AND EXISTS (SELECT 1 FROM auditoria_cortes c WHERE c.empresa_id = OLD.empresa_id AND c.secuencia >= OLD.secuencia) THEN
                            RETURN OLD;
                        END IF;
                    END IF;
                    RAISE EXCEPTION 'El registro de auditoría es inmutable';
                END; $$;
                CREATE TRIGGER proteger_eventos BEFORE UPDATE OR DELETE ON auditoria_eventos
                    FOR EACH ROW EXECUTE FUNCTION nexora_proteger_auditoria();
                CREATE TRIGGER proteger_cortes BEFORE UPDATE OR DELETE ON auditoria_cortes
                    FOR EACH ROW EXECUTE FUNCTION nexora_proteger_auditoria();
                CREATE TRIGGER impedir_truncar_eventos BEFORE TRUNCATE ON auditoria_eventos
                    FOR EACH STATEMENT EXECUTE FUNCTION nexora_proteger_auditoria();
                CREATE TRIGGER impedir_truncar_cortes BEFORE TRUNCATE ON auditoria_cortes
                    FOR EACH STATEMENT EXECUTE FUNCTION nexora_proteger_auditoria();
                SQL);
        } else {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER impedir_reemplazar_eventos BEFORE INSERT ON auditoria_eventos
                WHEN EXISTS (SELECT 1 FROM auditoria_eventos WHERE empresa_id = NEW.empresa_id AND secuencia = NEW.secuencia)
                BEGIN SELECT RAISE(ABORT, 'El registro de auditoría es inmutable'); END;
                CREATE TRIGGER impedir_reemplazar_cortes BEFORE INSERT ON auditoria_cortes
                WHEN EXISTS (SELECT 1 FROM auditoria_cortes WHERE empresa_id = NEW.empresa_id AND secuencia = NEW.secuencia)
                BEGIN SELECT RAISE(ABORT, 'El punto de control es inmutable'); END;
                CREATE TRIGGER proteger_eventos_actualizar BEFORE UPDATE ON auditoria_eventos
                BEGIN SELECT RAISE(ABORT, 'El registro de auditoría es inmutable'); END;
                CREATE TRIGGER proteger_eventos_eliminar BEFORE DELETE ON auditoria_eventos
                WHEN OLD.retener_hasta > strftime('%Y-%m-%d %H:%M:%f', 'now') OR NOT EXISTS (
                    SELECT 1 FROM auditoria_cortes c WHERE c.empresa_id = OLD.empresa_id AND c.secuencia >= OLD.secuencia
                )
                BEGIN SELECT RAISE(ABORT, 'El registro de auditoría es inmutable'); END;
                CREATE TRIGGER proteger_cortes_actualizar BEFORE UPDATE ON auditoria_cortes
                BEGIN SELECT RAISE(ABORT, 'El punto de control es inmutable'); END;
                CREATE TRIGGER proteger_cortes_eliminar BEFORE DELETE ON auditoria_cortes
                BEGIN SELECT RAISE(ABORT, 'El punto de control es inmutable'); END;
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['auditoria_eventos', 'auditoria_cortes', 'auditoria_cabeceras', 'auditoria_politicas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS nexora_proteger_auditoria()');
        }
    }
};
