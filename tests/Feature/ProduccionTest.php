<?php

use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function empresaProduccion(): Empresa
{
    $empresa = Empresa::create(['nombre' => 'Empresa ficticia', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::random(15), 'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => []]);
    foreach (['administracion', 'inventarios', 'compras', 'produccion', 'talento-humano'] as $clave) {
        $empresa->modulos()->create(['clave' => $clave]);
    }

    return $empresa;
}

function usuarioProduccion(Empresa $empresa, string $rol = 'administrador', ?int $cargo = null, array $roles = []): User
{
    $cuenta = User::create(['name' => 'Usuario ficticio', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $cuenta->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $cuenta->id, 'rol' => $rol, 'cargo_id' => $cargo, 'roles_modulos' => $roles]);

    return $cuenta;
}

beforeEach(function () {
    $this->withoutVite();
    $this->empresa = empresaProduccion();
    $this->otra = empresaProduccion();
    $this->admin = usuarioProduccion($this->empresa);
    $this->aprobador = usuarioProduccion($this->empresa);
    $this->ajeno = usuarioProduccion($this->otra);
    $sede = $this->empresa->sedes()->create(['codigo' => 'S', 'nombre' => 'Sede', 'ciudad' => 'Ciudad']);
    $planta = $this->empresa->plantas()->create(['codigo' => 'P', 'nombre' => 'Planta', 'sede_id' => $sede->id]);
    $this->area = $this->empresa->departamentos()->create(['codigo' => 'A', 'nombre' => 'Área', 'planta_id' => $planta->id]);
    $this->otraArea = $this->empresa->departamentos()->create(['codigo' => 'B', 'nombre' => 'Otra área', 'planta_id' => $planta->id]);
    $this->cargo = $this->empresa->cargos()->create(['codigo' => 'C', 'nombre' => 'Cargo', 'departamento_id' => $this->area->id]);
    $this->base = '/empresas/'.$this->empresa->id.'/administracion';
    $this->sesion = function (User $cuenta, ?Empresa $empresa = null) {
        $this->actingAs($cuenta)->withSession([ContextoEmpresa::SESION => ($empresa ?? $this->empresa)->id, 'password_hash_web' => $cuenta->password]);
    };
    ($this->sesion)($this->admin);
    $this->catalogo = function (string $tipo, array $datos) {
        return $this->postJson($this->base.'/catalogos/'.$tipo, ['codigo' => strtoupper($tipo), 'nombre' => ucfirst($tipo), 'activo' => true, ...$datos])->assertCreated()->json('id');
    };
    $this->unidad = ($this->catalogo)('unidades', ['decimales' => 2]);
    $this->articulo = ($this->catalogo)('articulos', ['unidad_id' => $this->unidad, 'tipo' => 'insumo']);
    $this->proveedor = ($this->catalogo)('proveedores', ['identificacion' => 'FICTICIO']);
    $this->almacen = ($this->catalogo)('almacenes', ['departamento_id' => $this->area->id]);
    $this->solicitud = fn (array $extras = []) => ['clave' => (string) Str::uuid(), 'tipo' => 'compra', 'almacen_id' => $this->almacen, 'articulo_id' => $this->articulo, 'proveedor_id' => $this->proveedor, 'cantidad' => '10.25', 'motivo' => 'Prueba de compra', ...$extras];
});

it('cierra una orden con dos lotes, retiene el producto y revierte el kardex exactamente una vez', function () {
    $producto = $this->postJson($this->base.'/catalogos/articulos', ['codigo' => 'TER', 'nombre' => 'Producto ficticio', 'activo' => true, 'unidad_id' => $this->unidad, 'tipo' => 'producto'])->assertCreated()->json('id');
    foreach (['ENT-A', 'ENT-B'] as $codigo) {
        ($this->sesion)($this->admin);
        $id = $this->postJson($this->base.'/solicitudes', ($this->solicitud)(['cantidad' => '10']))->assertCreated()->json('id');
        ($this->sesion)($this->aprobador);
        $this->postJson($this->base.'/solicitudes/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Confirmado'])->assertNoContent();
        $this->postJson($this->base.'/solicitudes/'.$id.'/cumplir', ['clave' => (string) Str::uuid(), 'lote' => $codigo, 'motivo' => 'Recepción'])->assertCreated();
    }
    ($this->sesion)($this->admin);
    $base = '/empresas/'.$this->empresa->id.'/produccion';
    $linea = $this->postJson($base.'/lineas', ['codigo' => 'L1', 'nombre' => 'Línea ficticia', 'departamento_id' => $this->area->id])->assertCreated()->json('id');
    $receta = ['articulo_id' => $producto, 'cantidad' => '10', 'ingredientes' => [['articulo_id' => $this->articulo, 'cantidad' => '10']]];
    $recetaId = $this->postJson($base.'/recetas', $receta)->assertCreated()->json('id');
    $this->postJson($base.'/recetas', [...$receta, 'cantidad' => '20'])->assertCreated();
    $this->assertDatabaseHas('prod_recetas', ['id' => $recetaId, 'version' => 1, 'cantidad' => 10000]);
    $plan = ['clave' => (string) Str::uuid(), 'receta_id' => $recetaId, 'linea_id' => $linea, 'almacen_id' => $this->almacen, 'cantidad' => '10', 'inicio' => '2027-01-01T08:00', 'fin' => '2027-01-01T16:00'];
    $orden = $this->postJson($base.'/ordenes', $plan)->assertCreated()->json('id');
    $this->postJson($base.'/ordenes', [...$plan, 'clave' => (string) Str::uuid()])->assertConflict();
    $ruta = $base.'/ordenes/'.$orden;
    $this->postJson($ruta.'/iniciar')->assertNoContent();
    $this->postJson($ruta.'/paradas', ['clave' => (string) Str::uuid(), 'minutos' => 15, 'motivo' => 'Ajuste ficticio'])->assertCreated();
    $saldos = DB::table('inv_existencias')->orderBy('id')->get();
    $cierre = ['clave' => (string) Str::uuid(), 'lote' => 'TER-A', 'buena' => '9', 'merma' => '1', 'consumos' => [['existencia_id' => $saldos[0]->id, 'cantidad' => '4'], ['existencia_id' => $saldos[1]->id, 'cantidad' => '6']]];
    $this->postJson($ruta.'/cerrar', [...$cierre, 'consumos' => [['existencia_id' => $saldos[0]->id, 'cantidad' => '4'], ['existencia_id' => $saldos[1]->id, 'cantidad' => '5']]])->assertUnprocessable();
    $this->assertDatabaseCount('inv_movimientos', 2);
    $lote = $this->postJson($ruta.'/cerrar', $cierre)->assertOk()->json('lote_id');
    $this->postJson($ruta.'/cerrar', $cierre)->assertOk()->assertJsonPath('lote_id', $lote);
    $this->postJson($ruta.'/cerrar', [...$cierre, 'lote' => 'OTRO'])->assertConflict();
    $this->assertDatabaseCount('inv_movimientos', 5);
    $this->assertDatabaseHas('inv_existencias', ['id' => $saldos[0]->id, 'cantidad' => 6000]);
    $this->assertDatabaseHas('inv_existencias', ['id' => $saldos[1]->id, 'cantidad' => 4000]);
    $this->assertDatabaseHas('inv_lotes', ['id' => $lote, 'estado_calidad' => 'retenido']);
    $this->assertDatabaseHas('prod_ordenes', ['id' => $orden, 'buena' => 9000, 'merma' => 1000]);
    $this->getJson($base.'/genealogia/'.$lote)->assertOk()->assertJsonCount(2, 'ordenes.0.entrada')->assertJsonPath('ordenes.0.salida', $lote);
    $this->getJson($base.'/genealogia/'.$saldos[0]->lote_id)->assertOk()->assertJsonPath('ordenes.0.salida', $lote);
    $salida = DB::table('inv_existencias')->where('lote_id', $lote)->value('id');
    $mov = DB::table('inv_movimientos')->where('existencia_id', $salida)->value('id');
    $this->postJson($this->base.'/movimientos', ['clave' => (string) Str::uuid(), 'existencia_id' => $salida, 'tipo' => 'consumo', 'cantidad' => '1', 'motivo' => 'Despacho incompatible'])->assertUnprocessable();
    $this->postJson($this->base.'/movimientos', ['clave' => (string) Str::uuid(), 'existencia_id' => $salida, 'tipo' => 'reversion', 'cantidad' => '9', 'motivo' => 'Intento directo', 'referencia_id' => $mov])->assertUnprocessable();
    $reversion = ['clave' => (string) Str::uuid(), 'motivo' => 'Corrección ficticia'];
    $this->postJson($ruta.'/revertir', $reversion)->assertNoContent();
    $this->postJson($ruta.'/revertir', $reversion)->assertNoContent();
    $this->assertDatabaseCount('inv_movimientos', 8);
    $this->assertDatabaseHas('inv_existencias', ['id' => $saldos[0]->id, 'cantidad' => 10000]);
    $this->assertDatabaseHas('inv_existencias', ['id' => $saldos[1]->id, 'cantidad' => 10000]);
    $this->assertDatabaseHas('inv_existencias', ['id' => $salida, 'cantidad' => 0]);
    $this->assertDatabaseHas('inv_lotes', ['id' => $lote, 'estado_calidad' => 'revertido']);
    $this->getJson($base.'/genealogia/'.$lote)->assertOk()->assertJsonPath('ordenes.0.estado', 'revertida');
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
    $lector = usuarioProduccion($this->empresa, 'integrante', $this->cargo->id, ['produccion' => 'lector']);
    ($this->sesion)($lector);
    $this->getJson($base.'/datos')->assertOk();
    $this->postJson($ruta.'/revertir', $reversion)->assertForbidden();
    ($this->sesion)($this->ajeno, $this->otra);
    $this->getJson($base.'/genealogia/'.$lote)->assertNotFound();
});
