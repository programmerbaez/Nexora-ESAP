<?php

namespace App\Modules\Produccion\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Modules\Administracion\Aplicacion\AmbitoOperativo;
use App\Modules\Inventarios\Aplicacion\Inventario;
use App\Modules\TalentoHumano\Aplicacion\AmbitoTalento;
use App\Modules\TalentoHumano\Aplicacion\Disponibilidad;
use App\Modules\TalentoHumano\Aplicacion\Intervalos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Produccion
{
    public function __construct(private readonly Inventario $inventario, private readonly Disponibilidad $disponibilidad, private readonly RegistroAuditoria $auditoria) {}

    public function lineas(AmbitoOperativo $a)
    {
        return $a->tabla('prod_lineas')->when($a->miembro->rol !== 'administrador', fn ($q) => $q->where('departamento_id', $a->miembro->cargo?->departamento_id));
    }

    public function ordenes(AmbitoOperativo $a)
    {
        return $a->tabla('prod_ordenes')->whereIn('linea_id', $this->lineas($a)->select('id'));
    }

    private function insertar(AmbitoOperativo $a, string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId(['empresa_id' => $a->empresa(), ...$datos, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function permiso(AmbitoOperativo $a, string $accion, ?int $area = null): void
    {
        abort_unless($a->permite('produccion', $accion, $area), 403);
    }

    private function registrar(ContextoAuditoria $c, string $entidad, int $id, AccionAuditoria $accion, array $datos): void
    {
        $this->auditoria->registrar($c, 'produccion', $accion, $entidad, $id, 'procesamiento', [], $datos);
    }

    public function linea(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            $this->permiso($a, 'aprobar', (int) $d['departamento_id']);
            $a->tabla('departamentos')->where('id', $d['departamento_id'])->firstOrFail();
            $d['codigo'] = mb_strtoupper(trim($d['codigo']));
            abort_if($a->tabla('prod_lineas')->where('codigo', $d['codigo'])->exists(), 409);
            $id = $this->insertar($a, 'prod_lineas', $d);
            $this->registrar($c, 'linea', $id, AccionAuditoria::Creacion, $d);

            return $id;
        });
    }

    public function receta(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            $this->permiso($a, 'aprobar');
            abort_unless($a->miembro->rol === 'administrador', 403);
            $a->tabla('adm_articulos')->where(['id' => $d['articulo_id'], 'tipo' => 'producto'])->firstOrFail();
            $cantidad = $this->inventario->cantidad($a, (int) $d['articulo_id'], $d['cantidad']);
            $version = (int) $a->tabla('prod_recetas')->where('articulo_id', $d['articulo_id'])->max('version') + 1;
            $id = $this->insertar($a, 'prod_recetas', ['articulo_id' => $d['articulo_id'], 'version' => $version, 'cantidad' => $cantidad]);
            foreach ($d['ingredientes'] as $i) {
                abort_if((int) $i['articulo_id'] === (int) $d['articulo_id'], 422);
                $this->insertar($a, 'prod_ingredientes', ['receta_id' => $id, 'articulo_id' => $i['articulo_id'], 'cantidad' => $this->inventario->cantidad($a, (int) $i['articulo_id'], $i['cantidad'])]);
            }
            $this->registrar($c, 'receta', $id, AccionAuditoria::Creacion, ['version' => $version, 'producto' => $d['articulo_id']]);

            return $id;
        });
    }

    private function personal(AmbitoOperativo $a, stdClass $linea, array $d): void
    {
        if (! isset($d['colaborador_id'])) {
            abort_if(isset($d['competencia_id']), 422, 'Asigne un colaborador para comprobar la competencia.');

            return;
        }
        $personas = $this->disponibilidad->consultar(new AmbitoTalento($a->miembro), 'produccion', (int) $linea->departamento_id, $d['inicio'], $d['fin'], isset($d['competencia_id']) ? (int) $d['competencia_id'] : null);
        abort_unless(collect($personas)->contains(fn ($p) => (int) $p['colaborador_id'] === (int) $d['colaborador_id'] && $p['disponible'] && $p['competencia_vigente']), 422, 'Colaborador sin disponibilidad o competencia vigente.');
    }

    public function planificar(AmbitoOperativo $a, ContextoAuditoria $c, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $d) {
            $linea = $this->lineas($a)->where('id', $d['linea_id'])->firstOrFail();
            $this->permiso($a, 'crear', (int) $linea->departamento_id);
            $almacen = $a->almacen((int) $d['almacen_id'], 'produccion', 'crear');
            abort_unless($linea->activa && $almacen->departamento_id === $linea->departamento_id, 422);
            $receta = $a->tabla('prod_recetas')->where('id', $d['receta_id'])->firstOrFail();
            $cantidad = $this->inventario->cantidad($a, (int) $receta->articulo_id, $d['cantidad']);
            abort_unless($cantidad % (int) $receta->cantidad === 0, 422, 'La orden debe contener un número entero de tandas de receta.');
            $periodo = Intervalos::normalizar(new AmbitoTalento($a->miembro), $d['inicio'], $d['fin']);
            $this->personal($a, $linea, $d);
            abort_if($a->tabla('prod_ordenes')->where('clave', $d['clave'])->exists(), 409);
            abort_if($a->tabla('prod_ordenes')->whereIn('estado', ['planificada', 'en_ejecucion'])->where(function ($q) use ($d) {
                $q->where('linea_id', $d['linea_id']);
                if (isset($d['colaborador_id'])) {
                    $q->orWhere('colaborador_id', $d['colaborador_id']);
                }
            })->where('inicio_utc', '<', $periodo['fin'])->where('fin_utc', '>', $periodo['inicio'])->exists(), 409, 'La línea o el colaborador ya están planificados.');
            $id = $this->insertar($a, 'prod_ordenes', [...$d, 'cantidad' => $cantidad, 'inicio_utc' => $periodo['inicio'], 'fin_utc' => $periodo['fin']]);
            $this->registrar($c, 'orden', $id, AccionAuditoria::Creacion, ['estado' => 'planificada']);

            return $id;
        });
    }

    private function orden(AmbitoOperativo $a, int $id, string $accion): stdClass
    {
        $o = $this->ordenes($a)->where('id', $id)->firstOrFail();
        $linea = $this->lineas($a)->where('id', $o->linea_id)->firstOrFail();
        $this->permiso($a, $accion, (int) $linea->departamento_id);

        return $o;
    }

    public function iniciar(AmbitoOperativo $a, ContextoAuditoria $c, int $id): void
    {
        $a->operar(function (AmbitoOperativo $a) use ($c, $id) {
            $o = $this->orden($a, $id, 'editar');
            if ($o->estado === 'en_ejecucion') {
                return;
            }
            abort_unless($o->estado === 'planificada', 409);
            $linea = $this->lineas($a)->where('id', $o->linea_id)->firstOrFail();
            abort_unless($linea->activa, 422);
            $this->personal($a, $linea, (array) $o);
            abort_if($a->tabla('prod_ordenes')->where('estado', 'en_ejecucion')->where(function ($q) use ($o) {
                $q->where('linea_id', $o->linea_id);
                if ($o->colaborador_id !== null) {
                    $q->orWhere('colaborador_id', $o->colaborador_id);
                }
            })->exists(), 409);
            $a->tabla('prod_ordenes')->where('id', $id)->update(['estado' => 'en_ejecucion', 'iniciada_en' => now(), 'updated_at' => now()]);
            $this->registrar($c, 'orden', $id, AccionAuditoria::Modificacion, ['estado' => 'en_ejecucion']);
        });
    }

    public function parada(AmbitoOperativo $a, ContextoAuditoria $c, int $id, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $id, $d) {
            $o = $this->orden($a, $id, 'editar');
            $previa = $a->tabla('prod_paradas')->where('clave', $d['clave'])->first();
            if ($previa) {
                abort_unless((int) $previa->orden_id === $id && (int) $previa->minutos === (int) $d['minutos'] && $previa->motivo === $d['motivo'], 409);

                return (int) $previa->id;
            }
            abort_unless($o->estado === 'en_ejecucion', 409);
            $parada = $this->insertar($a, 'prod_paradas', ['orden_id' => $id, ...$d]);
            $this->registrar($c, 'parada', $parada, AccionAuditoria::Creacion, ['orden' => $id, 'minutos' => $d['minutos']]);

            return $parada;
        });
    }

    public function cerrar(AmbitoOperativo $a, ContextoAuditoria $c, int $id, array $d): int
    {
        return $a->operar(function (AmbitoOperativo $a) use ($c, $id, $d) {
            $o = $this->orden($a, $id, 'editar');
            $huella = hash('sha256', json_encode($d, JSON_THROW_ON_ERROR));
            if ($o->estado === 'cerrada') {
                abort_unless($o->clave_cierre === $d['clave'] && $o->huella_cierre === $huella, 409);

                return (int) $o->lote_id;
            }
            abort_unless($o->estado === 'en_ejecucion', 409);
            abort_if($a->tabla('prod_ordenes')->where('clave_cierre', $d['clave'])->exists(), 409);
            $receta = $a->tabla('prod_recetas')->where('id', $o->receta_id)->firstOrFail();
            $linea = $this->lineas($a)->where('id', $o->linea_id)->firstOrFail();
            $buena = $this->inventario->cantidad($a, (int) $receta->articulo_id, $d['buena']);
            $merma = preg_match('/^0+(?:\.0{1,3})?$/D', $d['merma']) ? 0 : $this->inventario->cantidad($a, (int) $receta->articulo_id, $d['merma']);
            abort_unless($buena + $merma === (int) $o->cantidad, 422, 'Producto bueno más merma debe igualar lo planificado.');
            $tandas = intdiv((int) $o->cantidad, (int) $receta->cantidad);
            $esperado = [];
            foreach ($a->tabla('prod_ingredientes')->where('receta_id', $receta->id)->get() as $i) {
                abort_if($i->cantidad > intdiv(999999999999999, $tandas), 422);
                $esperado[$i->articulo_id] = (int) $i->cantidad * $tandas;
            }
            $real = [];
            foreach ($d['consumos'] as $i) {
                $saldo = $a->tabla('inv_existencias')->where('id', $i['existencia_id'])->firstOrFail();
                $almacen = $a->almacen((int) $saldo->almacen_id, 'produccion', 'editar');
                abort_unless($almacen->departamento_id === $linea->departamento_id, 403);
                $lote = $a->tabla('inv_lotes')->where('id', $saldo->lote_id)->firstOrFail();
                $cantidad = $this->inventario->cantidad($a, (int) $lote->articulo_id, $i['cantidad']);
                $real[$lote->articulo_id] = ($real[$lote->articulo_id] ?? 0) + $cantidad;
                $mov = $this->inventario->mover($a, $c, 'produccion', (int) $saldo->id, 'consumo', $i['cantidad'], (string) Str::uuid(), 'Consumo de orden '.$id);
                $this->insertar($a, 'prod_movimientos', ['orden_id' => $id, 'movimiento_id' => $mov, 'lote_id' => $lote->id, 'tipo' => 'consumo']);
            }
            ksort($real);
            ksort($esperado);
            abort_unless($real === $esperado, 422, 'Los consumos no corresponden a la receta versionada.');
            $salida = $this->inventario->salidaProduccion($a, $c, (int) $o->almacen_id, (int) $receta->articulo_id, $d['lote'], $d['vence_en'] ?? null, $buena);
            $this->insertar($a, 'prod_movimientos', ['orden_id' => $id, ...$salida, 'tipo' => 'salida']);
            $a->tabla('prod_ordenes')->where('id', $id)->update(['estado' => 'cerrada', 'buena' => $buena, 'merma' => $merma, 'lote_id' => $salida['lote_id'], 'clave_cierre' => $d['clave'], 'huella_cierre' => $huella, 'cerrada_en' => now(), 'updated_at' => now()]);
            $this->registrar($c, 'orden', $id, AccionAuditoria::Modificacion, ['estado' => 'cerrada', 'buena' => $buena, 'merma' => $merma, 'lote_id' => $salida['lote_id']]);

            return $salida['lote_id'];
        });
    }

    public function revertir(AmbitoOperativo $a, ContextoAuditoria $c, int $id, array $d): void
    {
        $a->operar(function (AmbitoOperativo $a) use ($c, $id, $d) {
            $o = $this->orden($a, $id, 'aprobar');
            if ($o->estado === 'revertida') {
                abort_unless($o->clave_reversion === $d['clave'] && $o->motivo_reversion === $d['motivo'], 409);

                return;
            }
            abort_unless($o->estado === 'cerrada', 409);
            abort_if($a->tabla('prod_ordenes')->where('clave_reversion', $d['clave'])->exists(), 409);
            foreach ($a->tabla('prod_movimientos')->where('orden_id', $id)->orderByDesc('id')->get() as $m) {
                $mov = $this->inventario->revertirProduccion($a, $c, $id, (int) $m->movimiento_id, $d['motivo']);
                $this->insertar($a, 'prod_movimientos', ['orden_id' => $id, 'movimiento_id' => $mov, 'lote_id' => $m->lote_id, 'tipo' => 'reversion']);
            }
            $a->tabla('prod_ordenes')->where('id', $id)->update(['estado' => 'revertida', 'clave_reversion' => $d['clave'], 'motivo_reversion' => $d['motivo'], 'updated_at' => now()]);
            $this->registrar($c, 'orden', $id, AccionAuditoria::Restauracion, ['estado' => 'revertida']);
        });
    }

    public function genealogia(AmbitoOperativo $a, int $lote): array
    {
        $this->permiso($a, 'consultar');
        $visibles = $a->tabla('inv_existencias')->whereIn('almacen_id', $a->almacenes()->select('id'))->select('lote_id');
        $a->tabla('inv_lotes')->whereIn('id', clone $visibles)->where('id', $lote)->firstOrFail();
        $ordenes = $this->ordenes($a)->whereIn('estado', ['cerrada', 'revertida']);
        $resultado = [];
        $vistos = [$lote => true];
        $cola = [$lote];
        while ($cola && count($resultado) < 200) {
            $actual = array_shift($cola);
            $entradas = $a->tabla('prod_movimientos')->where('tipo', 'consumo')->where('lote_id', $actual)->select('orden_id');
            $filas = (clone $ordenes)->where(fn ($q) => $q->where('lote_id', $actual)->orWhereIn('id', $entradas))->get();
            foreach ($filas as $o) {
                if (isset($resultado[$o->id])) {
                    continue;
                }
                $insumos = $a->tabla('prod_movimientos')->where(['orden_id' => $o->id, 'tipo' => 'consumo'])->whereIn('lote_id', clone $visibles)->pluck('lote_id')->unique()->values()->all();
                $salida = $a->tabla('inv_lotes')->whereIn('id', clone $visibles)->where('id', $o->lote_id)->value('id');
                $resultado[$o->id] = ['orden_id' => $o->id, 'estado' => $o->estado, 'entrada' => $insumos, 'salida' => $salida];
                foreach (array_filter([...$insumos, $salida]) as $vecino) {
                    if (! isset($vistos[$vecino])) {
                        $vistos[$vecino] = true;
                        $cola[] = $vecino;
                    }
                }
                if (count($resultado) >= 200) {
                    break;
                }
            }
        }

        return ['lotes' => $a->tabla('inv_lotes')->whereIn('id', array_keys($vistos))->get(), 'ordenes' => array_values($resultado), 'truncado' => count($resultado) >= 200];
    }
}
