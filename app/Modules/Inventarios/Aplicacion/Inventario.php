<?php

namespace App\Modules\Inventarios\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Calidad\Aplicacion\AmbitoCalidad;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Inventario
{
    public function __construct(private readonly RegistroAuditoria $auditoria) {}

    public function cantidad(AmbitoOperativo $ambito, int $articulo, string $valor): int
    {
        $fila = $ambito->tabla('adm_articulos')->where('id', $articulo)->firstOrFail();
        $unidad = $ambito->tabla('adm_unidades')->where('id', $fila->unidad_id)->firstOrFail();
        abort_unless($fila->activo && $unidad->activo, 422, 'Artículo o unidad inactivos.');

        return Cantidad::miles($valor, (int) $unidad->decimales);
    }

    public function existencia(AmbitoOperativo $ambito, int $almacen, int $articulo, string $codigo, ?string $vence): int
    {
        // Solo invocado por la recepción aprobada dentro de su transacción.
        $codigo = mb_strtoupper(trim($codigo));
        $lote = $ambito->tabla('inv_lotes')->where(['articulo_id' => $articulo, 'codigo' => $codigo])->first();
        if ($lote) {
            abort_unless($lote->estado_calidad === 'disponible', 422, 'Lote retenido o revertido.');
            abort_if($ambito->tabla('cal_inspecciones')->where('lote_id', $lote->id)->exists(), 422, 'No se incorpora stock a un lote inspeccionado.');
            abort_unless($lote->vence_en === $vence, 409, 'El lote ya existe con otro vencimiento.');
            $id = $lote->id;
        } else {
            $id = DB::table('inv_lotes')->insertGetId(['empresa_id' => $ambito->empresa(), 'articulo_id' => $articulo, 'codigo' => $codigo, 'vence_en' => $vence, 'created_at' => now(), 'updated_at' => now()]);
        }
        $saldo = $ambito->tabla('inv_existencias')->where(['almacen_id' => $almacen, 'lote_id' => $id])->first();

        return $saldo ? (int) $saldo->id : DB::table('inv_existencias')->insertGetId(['empresa_id' => $ambito->empresa(), 'almacen_id' => $almacen, 'lote_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function consultar(AmbitoOperativo $ambito, string $modulo = 'inventarios')
    {
        abort_unless($ambito->permite($modulo, 'consultar'), 403);

        return $ambito->tabla('inv_existencias')->whereIn('almacen_id', $ambito->almacenes()->select('id'));
    }

    /**
     * Contrato para dominios consumidores: reserva, consumo, liberación, consumo-reservado y retorno.
     * La referencia identifica la reserva o consumo original. La clave UUID identifica la intención.
     */
    public function mover(AmbitoOperativo $ambito, ContextoAuditoria $contexto, string $modulo, int $existencia, string $tipo, string $cantidad, string $clave, string $motivo, ?int $referencia = null): int
    {
        abort_unless(in_array($modulo, ['inventarios', 'produccion', 'mantenimiento'], true), 403);
        abort_unless(in_array($tipo, ['reserva', 'consumo', 'liberacion', 'consumo-reservado', 'retorno', 'reversion'], true), 422);

        return $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $modulo, $existencia, $tipo, $cantidad, $clave, $motivo, $referencia) {
            $saldo = $vigente->tabla('inv_existencias')->where('id', $existencia)->firstOrFail();
            $vigente->almacen((int) $saldo->almacen_id, $modulo, $tipo === 'reversion' ? 'aprobar' : 'editar', ! in_array($tipo, ['liberacion', 'retorno', 'reversion'], true));
            $lote = $vigente->tabla('inv_lotes')->where('id', $saldo->lote_id)->firstOrFail();
            $articulo = $vigente->tabla('adm_articulos')->where('id', $lote->articulo_id)->firstOrFail();
            $unidad = $vigente->tabla('adm_unidades')->where('id', $articulo->unidad_id)->firstOrFail();
            $miles = Cantidad::miles($cantidad, (int) $unidad->decimales);
            if (in_array($tipo, ['reserva', 'consumo', 'consumo-reservado'], true)) {
                abort_unless($articulo->activo && $unidad->activo, 422, 'Artículo o unidad inactivos.');
            }

            return $this->registrar($vigente, $contexto, $saldo, $tipo, $miles, $clave, $motivo, $referencia);
        });
    }

    /** Contrato interno para Compras: la solicitud y el saldo se autorizan en la misma transacción. */
    public function cumplir(AmbitoOperativo $ambito, ContextoAuditoria $contexto, stdClass $solicitud, int $existencia, string $clave, string $motivo): int
    {
        $saldo = $ambito->tabla('inv_existencias')->where(['id' => $existencia, 'almacen_id' => $solicitud->almacen_id])->firstOrFail();
        $lote = $ambito->tabla('inv_lotes')->where(['id' => $saldo->lote_id, 'articulo_id' => $solicitud->articulo_id])->firstOrFail();
        $ambito->almacen((int) $saldo->almacen_id, 'compras', 'editar');
        abort_unless($solicitud->estado === 'aprobada', 409);
        abort_unless($lote->id === $saldo->lote_id && $lote->estado_calidad === 'disponible', 422);

        return $this->registrar($ambito, $contexto, $saldo, $solicitud->tipo === 'compra' ? 'entrada' : 'consumo', (int) $solicitud->cantidad, $clave, $motivo, null, (int) $solicitud->id);
    }

    private function registrar(AmbitoOperativo $ambito, ContextoAuditoria $contexto, stdClass $saldo, string $tipo, int $cantidad, string $clave, string $motivo, ?int $referencia = null, ?int $solicitud = null, ?int $orden = null): int
    {
        abort_unless(Str::isUuid($clave) && $cantidad > 0 && mb_strlen(trim($motivo)) > 0 && mb_strlen($motivo) <= 500, 422);
        abort_unless($contexto->empresa === $ambito->empresa() && $contexto->usuario === $ambito->usuario(), 403);
        $previo = $ambito->tabla('inv_movimientos')->where('clave', $clave)->first();
        if ($previo) {
            abort_unless((int) $previo->actor_id === $ambito->usuario() && (int) $previo->existencia_id === (int) $saldo->id && $previo->tipo === $tipo
                && (int) $previo->cantidad === $cantidad && $previo->referencia_id === $referencia && $previo->solicitud_id === $solicitud && $previo->motivo === $motivo, 409);

            return (int) $previo->id;
        }
        $lote = $ambito->tabla('inv_lotes')->where('id', $saldo->lote_id)->firstOrFail();
        if (in_array($tipo, ['reserva', 'consumo', 'consumo-reservado'], true)) {
            abort_unless($lote->estado_calidad === 'disponible', 422, 'Lote no liberado por Calidad.');
            abort_if($lote->vence_en !== null && $lote->vence_en < now($ambito->miembro->empresa->zona_horaria)->toDateString(), 422, 'El lote está vencido.');
        }
        $requiere = in_array($tipo, ['liberacion', 'consumo-reservado', 'retorno', 'reversion'], true);
        abort_unless($requiere === ($referencia !== null), 422, 'Referencia de movimiento inválida.');
        $original = $referencia === null ? null : $ambito->tabla('inv_movimientos')->where(['id' => $referencia, 'existencia_id' => $saldo->id])->firstOrFail();
        if ($original) {
            $vinculo = $ambito->tabla('prod_movimientos')->where('movimiento_id', $referencia)->first();
            abort_if($vinculo && ($orden === null || (int) $vinculo->orden_id !== $orden), 422, 'Revierta el movimiento desde su orden de producción.');
            $usado = (int) $ambito->tabla('inv_movimientos')->where('referencia_id', $referencia)->sum('cantidad');
            $esperados = match ($tipo) {
                'liberacion', 'consumo-reservado' => ['reserva'],
                'retorno' => ['consumo', 'consumo-reservado'],
                'reversion' => ['entrada', 'consumo'],
            };
            abort_unless(in_array($original->tipo, $esperados, true) && $cantidad <= (int) $original->cantidad - $usado, 422, 'La referencia no tiene cantidad disponible.');
            // Una solicitud se revierte íntegramente, y solo a través del caso de uso autorizado.
            abort_if($original->solicitud_id !== null && ! ($tipo === 'reversion' && $solicitud === (int) $original->solicitud_id), 422, 'La reversión de una solicitud requiere el flujo de compras.');
            abort_if($tipo === 'reversion' && $cantidad !== (int) $original->cantidad, 422, 'La reversión debe ser total.');
        }
        [$delta, $reserva] = match ($tipo) {
            'entrada', 'retorno' => [$cantidad, 0],
            'consumo' => [-$cantidad, 0],
            'reserva' => [0, $cantidad],
            'liberacion' => [0, -$cantidad],
            'consumo-reservado' => [-$cantidad, -$cantidad],
            'reversion' => [-(int) $original->delta, 0],
        };
        $nuevo = (int) $saldo->cantidad + $delta;
        $reservado = (int) $saldo->reservada + $reserva;
        abort_if($nuevo < 0 || $reservado < 0 || $reservado > $nuevo || $nuevo > 999999999999999, 422, 'Existencias disponibles insuficientes o saldo inválido.');
        $ambito->tabla('inv_existencias')->where('id', $saldo->id)->update(['cantidad' => $nuevo, 'reservada' => $reservado, 'updated_at' => now()]);
        $id = DB::table('inv_movimientos')->insertGetId([
            'empresa_id' => $ambito->empresa(), 'existencia_id' => $saldo->id, 'solicitud_id' => $solicitud,
            'actor_id' => $ambito->usuario(), 'clave' => $clave, 'tipo' => $tipo, 'cantidad' => $cantidad,
            'delta' => $delta, 'delta_reserva' => $reserva, 'saldo' => $nuevo, 'saldo_reserva' => $reservado,
            'motivo' => $motivo, 'referencia_id' => $referencia, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->auditoria->registrar($contexto, 'inventarios', AccionAuditoria::Movimiento, 'movimiento-inventario', $id, 'procesamiento',
            ['saldo' => (int) $saldo->cantidad, 'reservada' => (int) $saldo->reservada], ['saldo' => $nuevo, 'reservada' => $reservado, 'tipo' => $tipo]);

        return $id;
    }

    /** Contrato interno: la orden autoriza y agrupa las operaciones en una sola transacción. */
    public function salidaProduccion(AmbitoOperativo $ambito, ContextoAuditoria $contexto, int $almacen, int $articulo, string $codigo, ?string $vence, int $cantidad): array
    {
        $ambito->almacen($almacen, 'produccion', 'editar');
        $codigo = mb_strtoupper(trim($codigo));
        abort_unless($codigo !== '', 422);
        abort_if($ambito->tabla('inv_lotes')->where(['articulo_id' => $articulo, 'codigo' => $codigo])->exists(), 409, 'El lote terminado debe ser nuevo.');
        $lote = DB::table('inv_lotes')->insertGetId(['empresa_id' => $ambito->empresa(), 'articulo_id' => $articulo, 'codigo' => $codigo, 'vence_en' => $vence, 'estado_calidad' => 'retenido', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('inv_existencias')->insertGetId(['empresa_id' => $ambito->empresa(), 'almacen_id' => $almacen, 'lote_id' => $lote, 'created_at' => now(), 'updated_at' => now()]);
        $saldo = $ambito->tabla('inv_existencias')->where('id', $id)->firstOrFail();
        $movimiento = $this->registrar($ambito, $contexto, $saldo, 'entrada', $cantidad, (string) Str::uuid(), 'Producto terminado en retención de Calidad');

        return ['lote_id' => $lote, 'movimiento_id' => $movimiento];
    }

    /** Contrato interno de Calidad: no modifica cantidades; protege el lote completo. */
    public function estadoCalidad(AmbitoOperativo $a, ContextoAuditoria $c, int $lote, string $estado): void
    {
        abort_unless(in_array($estado, ['retenido', 'disponible', 'rechazado'], true), 422);
        abort_unless(AmbitoCalidad::permiteLote($a, $lote, $estado === 'retenido' ? 'editar' : 'aprobar'), 403);
        $actual = $a->tabla('inv_lotes')->where('id', $lote)->firstOrFail();
        abort_if(in_array($actual->estado_calidad, ['revertido', 'rechazado'], true), 409);
        if ($estado === 'disponible') {
            abort_unless($actual->estado_calidad === 'retenido', 409);
            abort_if($actual->vence_en !== null && $actual->vence_en < now($a->miembro->empresa->zona_horaria)->toDateString(), 422, 'Lote vencido.');
        }
        $a->tabla('inv_lotes')->where('id', $lote)->update(['estado_calidad' => $estado, 'updated_at' => now()]);
        $this->auditoria->registrar($c, 'inventarios', AccionAuditoria::Retencion, 'lote', $lote, 'procesamiento', ['estado' => $actual->estado_calidad], ['estado' => $estado]);
    }

    public function revertirProduccion(AmbitoOperativo $ambito, ContextoAuditoria $contexto, int $orden, int $movimiento, string $motivo): int
    {
        $vinculo = $ambito->tabla('prod_movimientos')->where(['orden_id' => $orden, 'movimiento_id' => $movimiento])->firstOrFail();
        $original = $ambito->tabla('inv_movimientos')->where('id', $movimiento)->firstOrFail();
        $saldo = $ambito->tabla('inv_existencias')->where('id', $original->existencia_id)->firstOrFail();
        $ambito->almacen((int) $saldo->almacen_id, 'produccion', 'aprobar', false);
        if ($vinculo->tipo === 'salida') {
            $lote = $ambito->tabla('inv_lotes')->where('id', $saldo->lote_id)->firstOrFail();
            abort_unless($lote->estado_calidad === 'retenido', 409, 'Solo puede revertirse un lote retenido.');
            abort_if($ambito->tabla('cal_inspecciones')->where('lote_id', $lote->id)->exists(), 409, 'El lote tiene historial de Calidad: requiere disposición autorizada.');
            $ambito->tabla('inv_lotes')->where('id', $lote->id)->update(['estado_calidad' => 'revertido', 'updated_at' => now()]);
        }

        return $this->registrar($ambito, $contexto, $saldo, 'reversion', (int) $original->cantidad, (string) Str::uuid(), $motivo, $movimiento, null, $orden);
    }

    public function revertirSolicitud(AmbitoOperativo $ambito, ContextoAuditoria $contexto, stdClass $solicitud, string $clave, string $motivo): int
    {
        $original = $ambito->tabla('inv_movimientos')->where('solicitud_id', $solicitud->id)->whereIn('tipo', ['entrada', 'consumo'])->firstOrFail();
        $saldo = $ambito->tabla('inv_existencias')->where('id', $original->existencia_id)->firstOrFail();
        $ambito->almacen((int) $saldo->almacen_id, 'compras', 'aprobar', false);

        return $this->registrar($ambito, $contexto, $saldo, 'reversion', (int) $original->cantidad, $clave, $motivo, (int) $original->id, (int) $solicitud->id);
    }
}
