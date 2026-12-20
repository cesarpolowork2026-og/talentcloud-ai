<?php

use Database\Seeders\DemoSeeder;

// En la nube la demo no puede usar «password»: el repositorio (que publica esa contraseña) y la URL son públicos.
// DemoSeeder toma la contraseña de config('talentcloud.demo.contrasena') (DEMO_PASSWORD, secreto demo-password).

function contrasenaQueUsaLaDemo(): string
{
    $metodo = new ReflectionMethod(DemoSeeder::class, 'contrasenaDemo');

    return (string) $metodo->invoke(new DemoSeeder);
}

it('usa «password» en local si no se configura otra', function () {
    expect(config('talentcloud.demo.contrasena'))->toBe('password')
        ->and(contrasenaQueUsaLaDemo())->toBe('password');
});

it('usa la contraseña configurada para la nube', function () {
    config(['talentcloud.demo.contrasena' => 'Nube0a1b2c3d4e5f26']);

    expect(contrasenaQueUsaLaDemo())->toBe('Nube0a1b2c3d4e5f26');
});

it('no deja contraseñas escritas a mano en los seeders de la demo', function () {
    $archivos = array_merge(
        [database_path('seeders/DemoSeeder.php')],
        glob(database_path('seeders/Demo/*.php')) ?: [],
    );

    foreach ($archivos as $archivo) {
        expect(file_get_contents($archivo))->not->toContain("'password')")
            ->not->toContain('self::PASSWORD');
    }
});
