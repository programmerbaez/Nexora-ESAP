<?php

use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function empresaOperativa(): Empresa
{
    $empresa = Empresa::create(['nombre' => 'Empresa ficticia', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::random(15), 'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => []]);
    foreach (['administracion', 'inventarios', 'compras'] as $clave) {
        $empresa->modulos()->create(['clave' => $clave]);
    }

    return $empresa;
}

function usuarioOperativo(Empresa $empresa, string $rol = 'administrador', ?int $cargo = null, array $roles = []): User
{
    $cuenta = User::create(['name' => 'Usuario ficticio', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $cuenta->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $cuenta->id, 'rol' => $rol, 'cargo_id' => $cargo, 'roles_modulos' => $roles]);

    return $cuenta;
}

beforeEach(function () {
    $this->withoutVite();
    $this->empresa = empresaOperativa();
    $this->otra = empresaOperativa();
    $this->admin = usuarioOperativo($this->empresa);
    $this->aprobador = usuarioOperativo($this->empresa);
    $this->ajeno = usuarioOperativo($this->otra);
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

it('recibe una solicitud aprobada exactamente una vez y conserva el kardex y la auditoría', function () {
    $datos = ($this->solicitud)();
    $id = $this->postJson($this->base.'/solicitudes', $datos)->assertCreated()->json('id');
    $this->postJson($this->base.'/solicitudes', $datos)->assertCreated()->assertJsonPath('id', $id);
    $ruta = $this->base.'/solicitudes/'.$id;
    $recepcion = ['clave' => (string) Str::uuid(), 'lote' => 'L-01', 'motivo' => 'Recepción de prueba'];
    $this->postJson($ruta.'/cumplir', $recepcion)->assertConflict();
    $this->postJson($ruta.'/decision', ['decision' => 'aprobar', 'motivo' => 'Confirmado'])->assertForbidden();
    ($this->sesion)($this->aprobador);
    $this->postJson($ruta.'/decision', ['decision' => 'aprobar', 'motivo' => 'Confirmado'])->assertNoContent();
    $this->postJson($ruta.'/cumplir', $recepcion)->assertCreated();
    $this->postJson($ruta.'/cumplir', $recepcion)->assertCreated();
    $this->postJson($ruta.'/cumplir', [...$recepcion, 'lote' => 'OTRO'])->assertConflict();
    $this->assertDatabaseCount('inv_movimientos', 1);
    $this->assertDatabaseHas('inv_existencias', ['cantidad' => 10250, 'reservada' => 0]);
    $this->assertDatabaseHas('compras_solicitudes', ['id' => $id, 'estado' => 'recibida']);
    $this->getJson($this->base.'/datos')->assertOk()->assertJsonCount(1, 'movimientos')->assertJsonPath('movimientos.0.actor_id', $this->aprobador->id);
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
    $reversion = ['clave' => (string) Str::uuid(), 'motivo' => 'Reversión de prueba'];
    $this->postJson($ruta.'/revertir', $reversion)->assertCreated();
    $this->postJson($ruta.'/revertir', $reversion)->assertCreated();
    $this->assertDatabaseHas('inv_existencias', ['cantidad' => 0]);
    $this->assertDatabaseCount('inv_movimientos', 2);
    $this->assertDatabaseHas('compras_solicitudes', ['id' => $id, 'estado' => 'revertida']);
});

it('no modifica inventario al rechazar una solicitud y valida precisión y acceso cruzado', function () {
    $this->postJson($this->base.'/solicitudes', ($this->solicitud)(['cantidad' => '1.001']))->assertUnprocessable();
    $this->postJson($this->base.'/solicitudes', ($this->solicitud)(['cantidad' => '-1']))->assertUnprocessable();
    $id = $this->postJson($this->base.'/solicitudes', ($this->solicitud)())->assertCreated()->json('id');
    ($this->sesion)($this->aprobador);
    $this->postJson($this->base.'/solicitudes/'.$id.'/decision', ['decision' => 'rechazar', 'motivo' => 'No autorizado'])->assertNoContent();
    $this->postJson($this->base.'/solicitudes/'.$id.'/cumplir', ['clave' => (string) Str::uuid(), 'lote' => 'X', 'motivo' => 'Inválido'])->assertConflict();
    $this->assertDatabaseCount('inv_existencias', 0);
    $this->assertDatabaseCount('inv_movimientos', 0);
    ($this->sesion)($this->ajeno, $this->otra);
    $this->getJson($this->base.'/datos')->assertNotFound();
    $otraBase = '/empresas/'.$this->otra->id.'/administracion';
    $this->postJson($otraBase.'/solicitudes/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Acceso cruzado'])->assertNotFound();
    $this->postJson($otraBase.'/solicitudes', ($this->solicitud)())->assertNotFound();
});

it('reserva, consume, libera y retorna cantidades sin permitir saldo negativo ni duplicados', function () {
    $id = $this->postJson($this->base.'/solicitudes', ($this->solicitud)())->assertCreated()->json('id');
    ($this->sesion)($this->aprobador);
    $ruta = $this->base.'/solicitudes/'.$id;
    $this->postJson($ruta.'/decision', ['decision' => 'aprobar', 'motivo' => 'Confirmar'])->assertNoContent();
    $this->postJson($ruta.'/cumplir', ['clave' => (string) Str::uuid(), 'lote' => 'L', 'motivo' => 'Recepción'])->assertCreated();
    $existencia = DB::table('inv_existencias')->value('id');
    $mover = fn (array $datos) => $this->postJson($this->base.'/movimientos', ['clave' => (string) Str::uuid(), 'existencia_id' => $existencia, 'motivo' => 'Prueba', ...$datos]);
    $reserva = $mover(['tipo' => 'reserva', 'cantidad' => '5'])->assertCreated()->json('id');
    $mover(['tipo' => 'consumo', 'cantidad' => '6'])->assertUnprocessable();
    $consumo = $mover(['tipo' => 'consumo-reservado', 'cantidad' => '3', 'referencia_id' => $reserva])->assertCreated()->json('id');
    $mover(['tipo' => 'liberacion', 'cantidad' => '3', 'referencia_id' => $reserva])->assertUnprocessable();
    $mover(['tipo' => 'liberacion', 'cantidad' => '2', 'referencia_id' => $reserva])->assertCreated();
    $clave = (string) Str::uuid();
    $datos = ['clave' => $clave, 'tipo' => 'retorno', 'cantidad' => '1', 'referencia_id' => $consumo];
    $mover($datos)->assertCreated();
    $mover($datos)->assertCreated();
    $mover([...$datos, 'cantidad' => '2'])->assertConflict();
    $this->assertDatabaseHas('inv_existencias', ['cantidad' => 8250, 'reservada' => 0]);
    $this->postJson($ruta.'/revertir', ['clave' => (string) Str::uuid(), 'motivo' => 'Saldo insuficiente'])->assertUnprocessable();
    $this->assertDatabaseCount('inv_movimientos', 5);
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});

it('limita permisos por departamento y conserva el catálogo de organización vigente', function () {
    $lector = usuarioOperativo($this->empresa, 'integrante', $this->cargo->id, ['inventarios' => 'lector']);
    ($this->sesion)($this->admin);
    ($this->catalogo)('almacenes', ['codigo' => 'OTRO', 'departamento_id' => $this->otraArea->id]);
    ($this->sesion)($lector);
    $this->getJson($this->base.'/datos')->assertOk()->assertJsonCount(1, 'almacenes')->assertJsonCount(0, 'solicitudes');
    $this->postJson($this->base.'/catalogos/unidades', ['codigo' => 'NUEVO', 'nombre' => 'Nueva', 'activo' => true, 'decimales' => 0])->assertForbidden();
    $this->postJson($this->base.'/solicitudes', ($this->solicitud)())->assertForbidden();
    $this->empresa->membresias()->where('user_id', $lector->id)->update(['revocada_en' => now()]);
    $this->getJson($this->base.'/datos')->assertNotFound();
});
