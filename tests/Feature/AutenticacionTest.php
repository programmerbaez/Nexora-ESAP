<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

function cuentaDePrueba(array $atributos = []): array
{
    $clave = Str::random(32);
    $usuario = (new User)->forceFill([
        'name' => 'Persona de prueba',
        'email' => Str::uuid().'@nexora.test',
        'password' => $clave,
        'email_verified_at' => now(),
        ...$atributos,
    ]);
    $usuario->save();

    return [$usuario, $clave];
}

it('inicia sesión normalizando el correo y cierra la sesión', function () {
    [$usuario, $clave] = cuentaDePrueba();
    $this->post(route('login.store'), ['email' => strtoupper($usuario->email), 'password' => $clave, 'remember' => true])
        ->assertRedirect('/dashboard')->assertCookieMissing(Auth::guard()->getRecallerName());
    $this->assertAuthenticatedAs($usuario);
    $this->get('/dashboard')->assertOk();
    $this->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect(route('login'));
});

it('deniega el registro público y limita los intentos de acceso', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();

    for ($intento = 0; $intento < 5; $intento++) {
        $this->postJson(route('login.store'), ['email' => 'desconocido@nexora.test', 'password' => Str::random(20)])
            ->assertUnprocessable();
    }

    $this->postJson(route('login.store'), ['email' => 'desconocido@nexora.test', 'password' => Str::random(20)])
        ->assertTooManyRequests();
    $this->assertGuest();
});

it('recupera una contraseña con token de un solo uso y ofrece la misma respuesta para un correo desconocido', function () {
    Notification::fake();
    [$usuario, $anterior] = cuentaDePrueba();
    $respuesta = $this->postJson(route('password.email'), ['email' => $usuario->email])->assertOk()->json('message');
    $this->postJson(route('password.email'), ['email' => 'desconocido@nexora.test'])->assertOk()->assertJsonPath('message', $respuesta);

    $token = Notification::sent($usuario, ResetPassword::class)->sole()->token;
    $nueva = Str::random(32);
    $datos = ['token' => $token, 'email' => $usuario->email, 'password' => $nueva, 'password_confirmation' => $nueva];
    $this->withoutVite()->get(route('password.reset', ['token' => $token, 'email' => $usuario->email]))->assertOk();
    $this->postJson(route('password.update'), $datos)->assertOk();
    $this->postJson(route('password.update'), $datos)->assertUnprocessable();
    expect(Hash::check($nueva, $usuario->fresh()->password))->toBeTrue();
    expect(Hash::check($anterior, $usuario->fresh()->password))->toBeFalse();
});

it('bloquea el dashboard antes de verificar el correo y exige el enlace firmado del titular', function () {
    Notification::fake();
    [$usuario] = cuentaDePrueba(['email_verified_at' => null]);
    $this->actingAs($usuario)->get('/dashboard')->assertRedirect(route('verification.notice'));
    $this->post(route('verification.send'))->assertRedirect();
    Notification::assertSentTo($usuario, VerifyEmail::class);
    $parametros = ['id' => $usuario->id, 'hash' => sha1($usuario->email)];
    $this->get(route('verification.verify', $parametros))->assertForbidden();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinute(), $parametros))->assertRedirect();
    expect($usuario->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->actingAs($usuario->fresh())->get('/dashboard')->assertOk();
});

it('confirma un segundo factor TOTP y consume un código de recuperación tras iniciar sesión', function () {
    [$usuario, $clave] = cuentaDePrueba();
    $this->actingAs($usuario)->postJson(route('two-factor.enable'))->assertStatus(423);
    $this->withSession(['auth.password_confirmed_at' => time()])->postJson(route('two-factor.enable'))->assertOk();
    $usuario->refresh();
    expect($usuario->hasEnabledTwoFactorAuthentication())->toBeFalse();
    $codigo = (new Google2FA)->getCurrentOtp(decrypt($usuario->two_factor_secret));
    $this->postJson(route('two-factor.confirm'), ['code' => $codigo])->assertOk();
    $usuario->refresh();
    expect($usuario->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $recuperacion = $usuario->recoveryCodes()[0];

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => $clave])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['recovery_code' => $recuperacion])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($usuario);
    expect($usuario->fresh()->recoveryCodes())->not->toContain($recuperacion);
});

it('lista y revoca solamente las sesiones de la cuenta autenticada', function () {
    config(['session.driver' => 'database']);
    [$usuario, $clave] = cuentaDePrueba();
    [$otro] = cuentaDePrueba();
    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => $clave])->assertRedirect('/dashboard');
    $actual = session()->getId();
    $this->withCookie(config('session.cookie'), $actual);

    $filas = collect([$usuario->id, $otro->id])->map(fn ($id) => [
        'id' => Str::random(40),
        'user_id' => $id,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ])->all();
    DB::table('sessions')->insert($filas);
    $identificador = fn (string $id) => hash_hmac('sha256', $id, config('app.key'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->withoutVite()->get('/cuenta/seguridad')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('sesiones', 2));
    $this->delete('/cuenta/sesiones/'.$identificador($filas[1]['id']))->assertNotFound();
    $this->delete('/cuenta/sesiones/'.$identificador($actual))->assertNotFound();
    $this->delete('/cuenta/sesiones/'.$identificador($filas[0]['id']))->assertRedirect();
    $this->assertDatabaseMissing('sessions', ['id' => $filas[0]['id']]);
    $this->assertDatabaseHas('sessions', ['id' => $filas[1]['id']]);
});

it('cambia la contraseña con la clave actual e invalida otras sesiones', function () {
    config(['session.driver' => 'database']);
    [$usuario, $clave] = cuentaDePrueba();
    $id = Str::random(40);
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => time()]);
    $nueva = Str::random(32);
    $this->actingAs($usuario)->putJson('/cuenta/contrasena', [
        'current_password' => Str::random(32), 'password' => $nueva, 'password_confirmation' => $nueva,
    ])->assertUnprocessable();
    $this->putJson('/cuenta/contrasena', [
        'current_password' => $clave, 'password' => $nueva, 'password_confirmation' => $nueva,
    ])->assertOk();
    $this->assertDatabaseMissing('sessions', ['id' => $id]);
    expect(Hash::check($nueva, $usuario->fresh()->password))->toBeTrue();
});

it('protege los datos personales y mantiene privada la fotografía', function () {
    Storage::fake('local');
    [$usuario] = cuentaDePrueba();
    [$otro] = cuentaDePrueba();
    $this->get('/cuenta')->assertRedirect(route('login'));
    $this->actingAs($usuario)->patch('/cuenta', ['name' => 'Nuevo nombre', 'formato_fecha' => 'iso'])->assertRedirect();
    $this->patch('/cuenta/tema', ['tema' => 'oscuro'])->assertRedirect();
    $archivo = UploadedFile::fake()->createWithContent('perfil.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aAzsAAAAASUVORK5CYII='));
    $this->post('/cuenta/foto', ['foto' => $archivo])->assertRedirect();
    $usuario->refresh();
    Storage::disk('local')->assertExists($usuario->foto);
    $this->get('/cuenta/foto')->assertOk();
    session()->forget('password_hash_web');
    $this->actingAs($otro)->get('/cuenta/foto?v='.sha1($usuario->foto))->assertNotFound();
    expect($usuario->tema)->toBe('oscuro');
    expect($usuario->formato_fecha)->toBe('iso');
});

it('crea un único administrador inicial y limita las invitaciones a administradores verificados', function () {
    Notification::fake();
    $correo = 'administracion@nexora.test';
    $clave = Str::random(32);
    $this->artisan('nexora:administrador')
        ->expectsQuestion('Nombre del administrador', 'Administración de prueba')
        ->expectsQuestion('Correo del administrador', $correo)
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', $clave)
        ->expectsQuestion('Repite la contraseña', $clave)
        ->assertSuccessful();
    $this->artisan('nexora:administrador')->assertSuccessful();
    $administrador = User::where('email', $correo)->sole();
    expect($administrador->es_administrador)->toBeTrue();
    expect($administrador->hasVerifiedEmail())->toBeFalse();

    [$usuario] = cuentaDePrueba();
    $datos = ['name' => 'Cuenta invitada', 'email' => 'invitacion@nexora.test'];
    $this->actingAs($usuario)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/cuenta/invitaciones', $datos)->assertForbidden();
    session()->forget('password_hash_web');
    $this->actingAs($administrador)->post('/cuenta/invitaciones', $datos)->assertRedirect(route('verification.notice'));
    $administrador->markEmailAsVerified();
    $this->actingAs($administrador)->post('/cuenta/invitaciones', $datos)->assertRedirect();
    $invitada = User::where('email', $datos['email'])->sole();
    expect($invitada->es_administrador)->toBeFalse();
    Notification::assertSentTo($invitada, ResetPassword::class);
});
