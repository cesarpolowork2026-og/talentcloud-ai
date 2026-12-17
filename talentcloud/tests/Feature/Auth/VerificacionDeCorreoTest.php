<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerificarCorreo;
use Illuminate\Support\Facades\URL;

test('el enlace de verificación marca el correo y avisa que la cuenta quedó activa', function () {
    $user = User::factory()->postulante()->unverified()->create();

    $enlace = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $respuesta = $this->actingAs($user)->get($enlace);

    $respuesta->assertRedirect()->assertSessionHas('correo_verificado', true);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->followRedirects($respuesta)->assertOk()->assertSee('Tu correo quedó verificado');
});

test('la pantalla de verificación recuerda revisar la carpeta de spam', function () {
    $user = User::factory()->postulante()->unverified()->create();

    $this->actingAs($user)->get('/verify-email')->assertOk()->assertSee('carpeta de spam');
});

test('al verificar el correo, el postulante ve el mensaje para postulantes y la empresa el suyo', function () {
    $this->actingAs(User::factory()->postulante()->unverified()->create())->get('/verify-email')
        ->assertSee('Postula con tu CV y sigue cada proceso.')
        ->assertDontSee('Encuentra el talento que necesitas.');

    auth()->logout();

    $this->actingAs(User::factory()->unverified()->create())->get('/verify-email')
        ->assertSee('Encuentra el talento que necesitas.');
});

test('la pantalla de verificación muestra el correo al que se envió el enlace', function () {
    $user = User::factory()->unverified()->create(['email' => 'ana.torres@mailprueba.pe']);

    $this->actingAs($user)->get('/verify-email')->assertOk()->assertSee('ana.torres@mailprueba.pe');
});

test('con el correo ya verificado, la pantalla de verificación lleva al panel', function () {
    $user = User::factory()->postulante()->unverified()->create();

    $this->actingAs($user)->get('/verify-email')->assertOk();

    $user->markEmailAsVerified();

    $this->actingAs($user)->get('/verify-email')->assertRedirect();
});

test('el logo de los correos usa la dirección pública configurada (Gmail no alcanza localhost)', function () {
    $user = User::factory()->postulante()->unverified()->create();
    $correo = fn () => (string) (new VerificarCorreo)->toMail($user)->render();

    config(['talentcloud.correo.logo_url' => null]);

    expect($correo())->toContain(asset('marca/talentcloud-ai-correo.png'));

    config(['talentcloud.correo.logo_url' => 'https://talentcloudia.online/marca/talentcloud-ai-correo.png']);

    expect($correo())->toContain('src="https://talentcloudia.online/marca/talentcloud-ai-correo.png"');
});

test('el sitemap responde un XML válido', function () {
    $respuesta = $this->get('/sitemap.xml');

    $respuesta->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    expect(str_starts_with($respuesta->getContent(), '<?xml version="1.0" encoding="UTF-8"?>'))->toBeTrue()
        ->and(simplexml_load_string($respuesta->getContent()))->not->toBeFalse();
});
