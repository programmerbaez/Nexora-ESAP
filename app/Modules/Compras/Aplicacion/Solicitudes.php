<?php

namespace App\Modules\Compras\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use App\Modules\Inventarios\Aplicacion\Inventario;
use Illuminate\Support\Facades\DB;

final class Solicitudes
{
    public function __construct(private readonly Inventario $inventario, private readonly RegistroAuditoria $auditoria, private readonly RepositorioDocumental $documentos) {}

    public function crear(AmbitoOperativo $ambito, ContextoAuditoria $contexto, array $datos): int
    {
        return $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $datos) {
            $almacen = $vigente->almacen((int) $datos['almacen_id'], 'compras', 'crear');
            $cantidad = $this->inventario->cantidad($vigente, (int) $datos['articulo_id'], $datos['cantidad']);
            $proveedor = isset($datos['proveedor_id']) ? (int) $datos['proveedor_id'] : null;
            abort_unless(($datos['tipo'] === 'compra') === ($proveedor !== null), 422);
            if ($proveedor !== null) {
                $vigente->tabla('adm_proveedores')->where('id', $proveedor)->where('activo', true)->firstOrFail();
            }
            $centro = isset($datos['centro_costo_id']) ? (int) $datos['centro_costo_id'] : null;
            if ($centro !== null) {
                $vigente->tabla('centros_costos')->where(['id' => $centro, 'departamento_id' => $almacen->departamento_id])->firstOrFail();
            }
            $documento = $datos['documento_id'] ?? null;
            $contenido = [
                'tipo' => $datos['tipo'], 'almacen_id' => (int) $datos['almacen_id'], 'articulo_id' => (int) $datos['articulo_id'],
                'proveedor_id' => $proveedor, 'centro_costo_id' => $centro, 'cantidad' => $cantidad, 'motivo' => $datos['motivo'], 'documento_id' => $documento,
            ];
            $previo = $vigente->tabla('compras_solicitudes')->where('clave', $datos['clave'])->first();
            if ($previo) {
                abort_unless($previo->autor_id === $vigente->usuario() && array_intersect_key((array) $previo, $contenido) == $contenido, 409);

                return (int) $previo->id;
            }
            $id = DB::table('compras_solicitudes')->insertGetId(['empresa_id' => $vigente->empresa(), 'autor_id' => $vigente->usuario(), 'clave' => $datos['clave'], 'estado' => 'pendiente', ...$contenido, 'created_at' => now(), 'updated_at' => now()]);
            if ($documento !== null) {
                $this->documentos->vincular(new AccesoDocumental($vigente->miembro), $contexto, $documento, 'compras', (string) $id);
            }
            $this->auditoria->registrar($contexto, 'compras', AccionAuditoria::Creacion, 'solicitud-compra', $id, 'solicitud', despues: ['estado' => 'pendiente']);

            return $id;
        });
    }

    public function decidir(AmbitoOperativo $ambito, ContextoAuditoria $contexto, int $id, string $decision, string $motivo): void
    {
        $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $id, $decision, $motivo) {
            $fila = $vigente->tabla('compras_solicitudes')->where('id', $id)->firstOrFail();
            $vigente->almacen((int) $fila->almacen_id, 'compras', 'aprobar', false);
            abort_if((int) $fila->autor_id === $vigente->usuario(), 403, 'No puedes aprobar ni rechazar tu propia solicitud.');
            $estado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
            if ($fila->estado === $estado && $fila->decisor_id === $vigente->usuario() && $fila->motivo_decision === $motivo) {
                return;
            }
            abort_unless($fila->estado === 'pendiente', 409);
            $vigente->tabla('compras_solicitudes')->where('id', $id)->update(['estado' => $estado, 'decisor_id' => $vigente->usuario(), 'motivo_decision' => $motivo, 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'compras', AccionAuditoria::Aprobacion, 'solicitud-compra', $id, 'aprobacion', ['estado' => 'pendiente'], ['estado' => $estado]);
        });
    }

    public function cumplir(AmbitoOperativo $ambito, ContextoAuditoria $contexto, int $id, array $datos): int
    {
        return $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $id, $datos) {
            $fila = $vigente->tabla('compras_solicitudes')->where('id', $id)->firstOrFail();
            $vigente->almacen((int) $fila->almacen_id, 'compras', 'editar');
            $previo = $vigente->tabla('inv_movimientos')->where('clave', $datos['clave'])->first();
            if ($previo) {
                $saldo = $vigente->tabla('inv_existencias')->where('id', $previo->existencia_id)->firstOrFail();
                $lote = $vigente->tabla('inv_lotes')->where('id', $saldo->lote_id)->firstOrFail();
                $coincide = $fila->tipo === 'compra' ? $lote->codigo === mb_strtoupper(trim($datos['lote'] ?? '')) && $lote->vence_en === ($datos['vence_en'] ?? null) : $saldo->id === (int) ($datos['existencia_id'] ?? 0);
                abort_unless($previo->solicitud_id === $id && $previo->actor_id === $vigente->usuario() && $previo->motivo === $datos['motivo'] && $coincide && in_array($previo->tipo, ['entrada', 'consumo'], true), 409);

                return (int) $previo->id;
            }
            abort_unless($fila->estado === 'aprobada', 409);
            if ($fila->tipo === 'compra') {
                abort_unless(! empty($datos['lote']), 422, 'Indica el lote recibido.');
                abort_if(isset($datos['vence_en']) && $datos['vence_en'] < now($vigente->miembro->empresa->zona_horaria)->toDateString(), 422, 'No se recibe un lote vencido.');
                $vigente->tabla('adm_proveedores')->where('id', $fila->proveedor_id)->where('activo', true)->firstOrFail();
                $existencia = $this->inventario->existencia($vigente, (int) $fila->almacen_id, (int) $fila->articulo_id, $datos['lote'], $datos['vence_en'] ?? null);
            } else {
                abort_unless(isset($datos['existencia_id']), 422, 'Selecciona un lote de existencias.');
                $existencia = (int) $datos['existencia_id'];
            }
            $this->inventario->cantidad($vigente, (int) $fila->articulo_id, intdiv((int) $fila->cantidad, 1000).'.'.str_pad((string) ((int) $fila->cantidad % 1000), 3, '0', STR_PAD_LEFT));
            $movimiento = $this->inventario->cumplir($vigente, $contexto, $fila, $existencia, $datos['clave'], $datos['motivo']);
            $estado = $fila->tipo === 'compra' ? 'recibida' : 'entregada';
            $vigente->tabla('compras_solicitudes')->where('id', $id)->update(['estado' => $estado, 'updated_at' => now()]);
            $this->auditoria->registrar($contexto, 'compras', AccionAuditoria::Modificacion, 'solicitud-compra', $id, 'procesamiento', ['estado' => 'aprobada'], ['estado' => $estado]);

            return $movimiento;
        });
    }

    public function revertir(AmbitoOperativo $ambito, ContextoAuditoria $contexto, int $id, array $datos): int
    {
        return $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $id, $datos) {
            $fila = $vigente->tabla('compras_solicitudes')->where('id', $id)->firstOrFail();
            $vigente->almacen((int) $fila->almacen_id, 'compras', 'aprobar', false);
            abort_unless(in_array($fila->estado, ['recibida', 'entregada', 'revertida'], true), 409);
            $previo = $vigente->tabla('inv_movimientos')->where('clave', $datos['clave'])->first();
            abort_if($fila->estado === 'revertida' && ! $previo, 409);
            $movimiento = $this->inventario->revertirSolicitud($vigente, $contexto, $fila, $datos['clave'], $datos['motivo']);
            if ($fila->estado !== 'revertida') {
                $vigente->tabla('compras_solicitudes')->where('id', $id)->update(['estado' => 'revertida', 'updated_at' => now()]);
                $this->auditoria->registrar($contexto, 'compras', AccionAuditoria::Modificacion, 'solicitud-compra', $id, 'correccion', ['estado' => $fila->estado], ['estado' => 'revertida']);
            }

            return $movimiento;
        });
    }
}
