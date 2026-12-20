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

function empresaTalento(): Empresa
{
    $empresa = Empresa::create(['nombre' => 'Empresa ficticia', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::random(15), 'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => []]);
    foreach (['talento-humano', 'produccion', 'mantenimiento', 'sst'] as $clave) {
        $empresa->modulos()->create(['clave' => $clave]);
    }

    return $empresa;
}

function cuentaTalento(Empresa $empresa, string $rol, ?int $cargo = null, array $roles = []): User
{
    $cuenta = User::create(['name' => 'Cuenta ficticia', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(40)]);
    $cuenta->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $cuenta->id, 'rol' => $rol, 'cargo_id' => $cargo, 'roles_modulos' => $roles]);

    return $cuenta;
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('documentos');
    config(['documentos.disco' => 'documentos', 'documentos.cuarentena' => false]);
    $this->empresa = empresaTalento();
    $this->otra = empresaTalento();
    $sede = $this->empresa->sedes()->create(['codigo' => 'S', 'nombre' => 'Sede', 'ciudad' => 'Ciudad']);
    $planta = $this->empresa->plantas()->create(['codigo' => 'P', 'nombre' => 'Planta', 'sede_id' => $sede->id]);
    $this->area = $this->empresa->departamentos()->create(['codigo' => 'A', 'nombre' => 'Área', 'planta_id' => $planta->id]);
    $this->otraArea = $this->empresa->departamentos()->create(['codigo' => 'B', 'nombre' => 'Otra área', 'planta_id' => $planta->id]);
    $this->cargo = $this->empresa->cargos()->create(['codigo' => 'C', 'nombre' => 'Cargo', 'departamento_id' => $this->area->id]);
    $this->otroCargo = $this->empresa->cargos()->create(['codigo' => 'D', 'nombre' => 'Otro cargo', 'departamento_id' => $this->otraArea->id]);
    $this->admin = cuentaTalento($this->empresa, 'administrador');
    $this->empleado = cuentaTalento($this->empresa, 'integrante', $this->cargo->id);
    $this->jefe = cuentaTalento($this->empresa, 'integrante', $this->cargo->id, ['talento-humano' => 'supervisor']);
    $this->operativo = cuentaTalento($this->empresa, 'integrante', $this->cargo->id, ['produccion' => 'lector']);
    $this->fuera = cuentaTalento($this->empresa, 'integrante', $this->otroCargo->id, ['talento-humano' => 'supervisor']);
    $this->ajeno = cuentaTalento($this->otra, 'administrador');
    $this->base = '/empresas/'.$this->empresa->id.'/talento-humano';
    $this->sesion = function (User $cuenta, ?Empresa $empresa = null) {
        $this->actingAs($cuenta)->withSession([ContextoEmpresa::SESION => ($empresa ?? $this->empresa)->id, 'password_hash_web' => $cuenta->password]);
    };
    ($this->sesion)($this->admin);
    $this->alta = ['codigo' => 'EMP-01', 'nombre' => 'Colaborador ficticio', 'cargo_id' => $this->cargo->id, 'user_id' => $this->empleado->id, 'alta_en' => '2026-01-01'];
    $this->id = $this->postJson($this->base.'/colaboradores', $this->alta)->assertCreated()->json('id');
    $this->periodo = ['colaborador_id' => $this->id, 'inicio' => '2027-01-05T08:00', 'fin' => '2027-01-05T16:00'];
});

it('asigna turnos, impide solapamientos y aprueba una ausencia por un gestor distinto', function () {
    $this->get($this->base)->assertOk();
    $this->postJson($this->base.'/turnos', $this->periodo)->assertCreated();
    $this->postJson($this->base.'/turnos', $this->periodo)->assertUnprocessable();
    $this->assertDatabaseHas('th_turnos', ['colaborador_id' => $this->id, 'inicio' => '2027-01-05 13:00:00']);
    ($this->sesion)($this->empleado);
    $this->getJson($this->base.'/datos')->assertOk()->assertJsonCount(1, 'colaboradores')->assertJsonCount(1, 'turnos');
    $this->postJson($this->base.'/turnos', $this->periodo)->assertForbidden();
    $solicitud = [...$this->periodo, 'clave' => (string) Str::uuid()];
    $id = $this->postJson($this->base.'/ausencias', $solicitud)->assertCreated()->json('id');
    $this->postJson($this->base.'/ausencias', $solicitud)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson($this->base.'/ausencias/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Prueba'])->assertForbidden();
    ($this->sesion)($this->jefe);
    $this->postJson($this->base.'/ausencias/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Razón administrativa ficticia'])->assertNoContent();
    $this->postJson($this->base.'/ausencias/'.$id.'/decision', ['decision' => 'aprobar', 'motivo' => 'Razón administrativa ficticia'])->assertNoContent();
    expect(DB::table('th_ausencias')->where('id', $id)->value('motivo_decision'))->not->toBe('Razón administrativa ficticia');
    ($this->sesion)($this->operativo);
    $consulta = http_build_query(['modulo' => 'produccion', 'departamento_id' => $this->area->id, 'inicio' => $this->periodo['inicio'], 'fin' => $this->periodo['fin']]);
    $this->getJson($this->base.'/disponibilidad?'.$consulta)->assertOk()->assertExactJson([['colaborador_id' => $this->id, 'disponible' => false, 'competencia_vigente' => true]]);
    $this->getJson($this->base.'/datos')->assertForbidden();
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});

it('genera alertas de formación, devuelve competencia y disponibilidad mínimas y revoca vigencias', function () {
    $this->travelTo(now()->setDate(2027, 1, 1)->setTime(15, 0));
    $competencia = $this->postJson($this->base.'/competencias', ['codigo' => 'SEG', 'nombre' => 'Certificado ficticio', 'activa' => true])->assertCreated()->json('id');
    $formacion = $this->postJson($this->base.'/formaciones', ['colaborador_id' => $this->id, 'competencia_id' => $competencia, 'obtenida_en' => '2026-12-01', 'vence_en' => '2027-01-20'])->assertCreated()->json('id');
    $this->postJson($this->base.'/turnos', $this->periodo)->assertCreated();
    $this->getJson($this->base.'/datos')->assertOk()->assertJsonPath('alertas.0.id', $formacion)->assertJsonPath('alertas.0.vencida', false);
    $consulta = http_build_query(['modulo' => 'produccion', 'departamento_id' => $this->area->id, 'competencia_id' => $competencia, 'inicio' => $this->periodo['inicio'], 'fin' => $this->periodo['fin']]);
    ($this->sesion)($this->operativo);
    $this->getJson($this->base.'/disponibilidad?'.$consulta)->assertOk()->assertExactJson([['colaborador_id' => $this->id, 'disponible' => true, 'competencia_vigente' => true]]);
    ($this->sesion)($this->admin);
    $this->patchJson($this->base.'/formaciones/'.$formacion.'/revocar')->assertNoContent();
    $this->getJson($this->base.'/datos')->assertJsonCount(0, 'alertas');
    ($this->sesion)($this->operativo);
    $this->getJson($this->base.'/disponibilidad?'.$consulta)->assertOk()->assertExactJson([['colaborador_id' => $this->id, 'disponible' => true, 'competencia_vigente' => false]]);
    $this->travelBack();
});

it('protege el expediente incluso por URL documental y no deja copiar ni acceder desde otra área', function () {
    $docs = '/empresas/'.$this->empresa->id.'/documentos';
    $this->post($docs.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('archivo-ficticio.txt', 'Contenido de prueba')], 'rutas' => ['archivo-ficticio.txt']])->assertRedirect()->assertSessionHasNoErrors();
    $doc = DB::table('documentos_nodos')->where('nombre', 'archivo-ficticio.txt')->first();
    // Una ACL explícita existente no basta cuando pasa a expediente.
    $this->patch($docs.'/'.$doc->id.'/permiso', ['user_id' => $this->operativo->id, 'nivel' => 'lectura'])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($this->base.'/colaboradores/'.$this->id.'/expedientes', ['documento_id' => $doc->id])->assertCreated();
    $this->getJson($this->base.'/datos')->assertJsonPath('expedientes.0.nombre', 'archivo-ficticio.txt');
    $this->postJson($docs.'/'.$doc->id.'/traslado', ['version' => 1, 'nombre' => 'copia.txt', 'copiar' => true])->assertUnprocessable();
    ($this->sesion)($this->operativo);
    $this->get($docs.'/'.$doc->id.'/descargar')->assertNotFound();
    ($this->sesion)($this->fuera);
    $this->getJson($this->base.'/datos')->assertJsonCount(0, 'colaboradores')->assertJsonCount(0, 'expedientes');
    $this->postJson($this->base.'/colaboradores/'.$this->id.'/expedientes', ['documento_id' => $doc->id])->assertNotFound();
    ($this->sesion)($this->ajeno, $this->otra);
    $this->getJson($this->base.'/datos')->assertNotFound();
    $this->get('/empresas/'.$this->otra->id.'/documentos/'.$doc->id.'/descargar')->assertNotFound();
});

it('retira al colaborador, revoca la membresía y conserva su historial sin reactivación accidental', function () {
    $this->postJson($this->base.'/turnos', $this->periodo)->assertCreated();
    $this->patchJson($this->base.'/colaboradores/'.$this->id.'/baja')->assertNoContent();
    expect(DB::table('membresias')->where(['empresa_id' => $this->empresa->id, 'user_id' => $this->empleado->id])->value('revocada_en'))->not->toBeNull();
    expect(DB::table('th_asignaciones')->where('colaborador_id', $this->id)->value('fin'))->not->toBeNull();
    $this->assertDatabaseCount('th_turnos', 1);
    $this->postJson('/empresas/'.$this->empresa->id.'/membresias', ['correo' => $this->empleado->email, 'rol' => 'integrante', 'cargo_id' => $this->cargo->id])->assertUnprocessable();
    ($this->sesion)($this->empleado);
    $this->getJson($this->base.'/datos')->assertNotFound();
});
