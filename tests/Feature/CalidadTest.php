<?php

use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function empresaCalidad(): Empresa
{
    $empresa = Empresa::create(['nombre' => 'Empresa ficticia', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::random(15), 'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => []]);
    foreach (['administracion', 'inventarios', 'compras', 'produccion', 'talento-humano', 'calidad'] as $clave) {
        $empresa->modulos()->create(['clave' => $clave]);
    }

    return $empresa;
}

function usuarioCalidad(Empresa $empresa, string $rol = 'administrador', ?int $cargo = null, array $roles = []): User
{
    $cuenta = User::create(['name' => 'Usuario ficticio', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $cuenta->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $cuenta->id, 'rol' => $rol, 'cargo_id' => $cargo, 'roles_modulos' => $roles]);

    return $cuenta;
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('documentos');
    config(['documentos.disco' => 'documentos', 'documentos.cuarentena' => false]);
    $this->empresa = empresaCalidad();
    $this->otra = empresaCalidad();
    $this->admin = usuarioCalidad($this->empresa);
    $this->aprobador = usuarioCalidad($this->empresa);
    $this->ajeno = usuarioCalidad($this->otra);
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

it('retiene resultados fuera de especificación, impide despacho y exige CAPA verificada antes de reinspección', function () {
    $producto = $this->postJson($this->base.'/catalogos/articulos', ['codigo' => 'TER', 'nombre' => 'Producto ficticio', 'activo' => true, 'unidad_id' => $this->unidad, 'tipo' => 'producto'])->assertCreated()->json('id');
    $id = $this->postJson($this->base.'/solicitudes', ($this->solicitud)(['cantidad' => '10']))->assertCreated()->json('id');
    ($this->sesion)($this->aprobador);
    $this->postJson($this->base.'/solicitudes/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Confirmado'])->assertNoContent();
    $this->postJson($this->base.'/solicitudes/'.$id.'/cumplir', ['clave' => (string) Str::uuid(), 'lote' => 'ENT', 'motivo' => 'Recepción'])->assertCreated();
    ($this->sesion)($this->admin);
    $prod = '/empresas/'.$this->empresa->id.'/produccion';
    $linea = $this->postJson($prod.'/lineas', ['codigo' => 'L1', 'nombre' => 'Línea ficticia', 'departamento_id' => $this->area->id])->assertCreated()->json('id');
    $receta = $this->postJson($prod.'/recetas', ['articulo_id' => $producto, 'cantidad' => '10', 'ingredientes' => [['articulo_id' => $this->articulo, 'cantidad' => '10']]])->assertCreated()->json('id');
    $orden = $this->postJson($prod.'/ordenes', ['clave' => (string) Str::uuid(), 'receta_id' => $receta, 'linea_id' => $linea, 'almacen_id' => $this->almacen, 'cantidad' => '10', 'inicio' => '2027-01-01T08:00', 'fin' => '2027-01-01T16:00'])->assertCreated()->json('id');
    $this->postJson($prod.'/ordenes/'.$orden.'/iniciar')->assertNoContent();
    $entrada = DB::table('inv_existencias')->value('id');
    $lote = $this->postJson($prod.'/ordenes/'.$orden.'/cerrar', ['clave' => (string) Str::uuid(), 'lote' => 'TER-A', 'buena' => '10', 'merma' => '0', 'consumos' => [['existencia_id' => $entrada, 'cantidad' => '10']]])->assertOk()->json('lote_id');
    $saldo = DB::table('inv_existencias')->where('lote_id', $lote)->value('id');
    $mov = ['clave' => (string) Str::uuid(), 'existencia_id' => $saldo, 'tipo' => 'consumo', 'cantidad' => '1', 'motivo' => 'Despacho ficticio'];
    $this->postJson($this->base.'/movimientos', $mov)->assertUnprocessable();
    $doc = '/empresas/'.$this->empresa->id.'/documentos';
    $this->post($doc.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('evidencia.txt', 'Evidencia ficticia, versión inicial.')], 'rutas' => ['evidencia.txt']])->assertRedirect()->assertSessionHasNoErrors();
    $nodo = DB::table('documentos_nodos')->where('nombre', 'evidencia.txt')->first();
    $cal = '/empresas/'.$this->empresa->id.'/calidad';
    $espec = $this->postJson($cal.'/especificaciones', ['articulo_id' => $producto, 'parametros' => [['nombre' => 'Indicador ficticio', 'unidad' => 'u', 'minimo' => '1', 'maximo' => '2']]])->assertCreated()->json('id');
    $plan = $this->postJson($cal.'/planes', ['especificacion_id' => $espec, 'muestras' => 2])->assertCreated()->json('id');
    $operador = usuarioCalidad($this->empresa, 'integrante', $this->cargo->id, ['calidad' => 'operador']);
    ($this->sesion)($operador);
    $abrir = ['clave' => (string) Str::uuid(), 'lote_id' => $lote, 'plan_id' => $plan];
    $ins = $this->postJson($cal.'/inspecciones', $abrir)->assertCreated()->json('id');
    $this->postJson($cal.'/inspecciones', $abrir)->assertCreated()->assertJsonPath('id', $ins);
    $this->assertDatabaseHas('cal_inspecciones', ['id' => $ins, 'orden_id' => $orden]);
    $ruta = $cal.'/inspecciones/'.$ins;
    $this->postJson($ruta.'/muestras', ['numero' => 1, 'valores' => ['3']])->assertCreated();
    $this->postJson($ruta.'/muestras', ['numero' => 2, 'valores' => ['1.5']])->assertCreated();
    $this->assertDatabaseCount('cal_no_conformidades', 1);
    $this->assertDatabaseHas('inv_lotes', ['id' => $lote, 'estado_calidad' => 'retenido']);
    $datos = ['decision' => 'liberar', 'motivo' => 'Evidencia ficticia', 'documento_id' => $nodo->id, 'documento_version' => 1];
    $this->postJson($ruta.'/decision', $datos)->assertForbidden();
    ($this->sesion)($this->admin);
    $this->postJson($ruta.'/decision', $datos)->assertUnprocessable();
    $this->postJson($ruta.'/decision', [...$datos, 'decision' => 'cuarentena'])->assertNoContent();
    $this->postJson($this->base.'/movimientos', $mov)->assertUnprocessable();
    $nc = DB::table('cal_no_conformidades')->value('id');
    $capa = $cal.'/capa/'.$nc;
    $this->postJson($capa.'/cerrar')->assertConflict();
    $this->postJson($capa.'/planificar', ['responsable_id' => $operador->id, 'causa' => 'Causa ficticia', 'acciones' => 'Acciones ficticias', 'vence_en' => '2027-01-05'])->assertNoContent();
    ($this->sesion)($operador);
    $this->postJson($capa.'/ejecutar')->assertNoContent();
    $this->postJson($capa.'/verificar', ['eficaz' => true, 'verificacion' => 'Verificado'])->assertForbidden();
    ($this->sesion)($this->admin);
    $this->postJson($capa.'/verificar', ['eficaz' => true, 'verificacion' => 'Ensayo ficticio eficaz'])->assertNoContent();
    $this->postJson($capa.'/cerrar')->assertNoContent();
    $this->assertDatabaseHas('cal_no_conformidades', ['id' => $nc, 'estado' => 'cerrada', 'verificador_id' => $this->admin->id]);
    $ins2 = $this->postJson($cal.'/inspecciones', [...$abrir, 'clave' => (string) Str::uuid()])->assertCreated()->json('id');
    $ruta2 = $cal.'/inspecciones/'.$ins2;
    $this->postJson($ruta2.'/decision', $datos)->assertUnprocessable();
    $this->postJson($ruta2.'/muestras', ['numero' => 1, 'valores' => ['1.25']])->assertCreated();
    $this->postJson($ruta2.'/muestras', ['numero' => 2, 'valores' => ['2']])->assertCreated();
    $this->postJson($ruta2.'/decision', $datos)->assertNoContent();
    $this->assertDatabaseHas('inv_lotes', ['id' => $lote, 'estado_calidad' => 'disponible']);
    $this->postJson($this->base.'/movimientos', $mov)->assertCreated();
    $this->post($doc.'/'.$nodo->id.'/versiones', ['version' => 1, 'cambio' => 'Nueva evidencia', 'archivo' => UploadedFile::fake()->createWithContent('evidencia.txt', 'Otro contenido.')])->assertSessionHasNoErrors();
    expect($this->get($doc.'/'.$nodo->id.'/versiones/1/descargar')->assertOk()->streamedContent())->toBe('Evidencia ficticia, versión inicial.');
    $this->getJson($cal.'/datos')->assertOk()->assertJsonCount(2, 'inspecciones');
    $this->assertDatabaseHas('com_outbox', ['tipo' => 'calidad', 'recurso_id' => $ins2, 'user_id' => $operador->id]);
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
    $lector = usuarioCalidad($this->empresa, 'integrante', $this->cargo->id, ['calidad' => 'lector']);
    ($this->sesion)($lector);
    $this->getJson($cal.'/datos')->assertOk()->assertJsonPath('decisiones.0.evidencia', null);
    $this->postJson($ruta2.'/decision', $datos)->assertForbidden();
    $ajeno = usuarioCalidad($this->empresa, 'integrante', $this->empresa->cargos()->create(['codigo' => 'AJ', 'nombre' => 'Otro cargo', 'departamento_id' => $this->otraArea->id])->id, ['calidad' => 'supervisor']);
    ($this->sesion)($ajeno);
    $this->getJson($cal.'/datos')->assertOk()->assertJsonCount(0, 'inspecciones');
    $this->postJson($ruta2.'/decision', $datos)->assertNotFound();
    ($this->sesion)($this->ajeno, $this->otra);
    $this->getJson($cal.'/datos')->assertNotFound();
});
