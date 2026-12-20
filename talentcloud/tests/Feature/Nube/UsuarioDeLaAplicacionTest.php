<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * El usuario de la base de la aplicación en la nube (talentcloud:preparar-usuario-app): lee y escribe datos, pero no
 * puede cambiar el esquema. La prueba corre dentro de la transacción del test (el rol se descarta al terminar).
 */

it('crea un usuario que lee y escribe datos pero no cambia el esquema', function () {
    config(['talentcloud.nube.db_password_app' => str_repeat('x', 32)]);
    User::factory()->create();

    $this->artisan('talentcloud:preparar-usuario-app', ['--usuario' => 'talentcloud_app_prueba'])->assertSuccessful();

    DB::statement('SET ROLE talentcloud_app_prueba');
    try {
        expect(DB::table('users')->count())->toBeGreaterThan(0);
        DB::table('users')->update(['updated_at' => now()]);

        DB::statement('SAVEPOINT intento_de_cambiar_el_esquema');
        expect(fn () => DB::statement('CREATE TABLE intrusa (id int)'))->toThrow(QueryException::class);
        DB::statement('ROLLBACK TO SAVEPOINT intento_de_cambiar_el_esquema');

        DB::statement('SAVEPOINT intento_de_borrar_una_tabla');
        expect(fn () => DB::statement('DROP TABLE users'))->toThrow(QueryException::class);
        DB::statement('ROLLBACK TO SAVEPOINT intento_de_borrar_una_tabla');
    } finally {
        DB::statement('RESET ROLE');
    }
});

it('es idempotente y no acepta una contraseña corta ni un nombre raro', function () {
    config(['talentcloud.nube.db_password_app' => str_repeat('y', 32)]);
    $this->artisan('talentcloud:preparar-usuario-app', ['--usuario' => 'talentcloud_app_prueba'])->assertSuccessful();
    $this->artisan('talentcloud:preparar-usuario-app', ['--usuario' => 'talentcloud_app_prueba'])->assertSuccessful();

    $this->artisan('talentcloud:preparar-usuario-app', ['--usuario' => 'x; DROP TABLE users'])->assertFailed();

    config(['talentcloud.nube.db_password_app' => 'corta']);
    $this->artisan('talentcloud:preparar-usuario-app', ['--usuario' => 'talentcloud_app_prueba'])->assertFailed();
});
