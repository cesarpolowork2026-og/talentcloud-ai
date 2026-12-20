<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea (o actualiza) el usuario de la base con el que corre la aplicación en la nube: solo puede leer y escribir datos,
 * nunca cambiar el esquema. Lo ejecuta una vez el Job de migraciones, conectado como el dueño del esquema
 * (talentcloud_migraciones), con la contraseña nueva en DB_PASSWORD_APP (Secret Manager). Es idempotente.
 *
 * Los privilegios por defecto cubren las tablas y secuencias que creen las migraciones futuras.
 */
class PrepararUsuarioDeLaAplicacion extends Command
{
    protected $signature = 'talentcloud:preparar-usuario-app {--usuario=talentcloud_app}';

    protected $description = 'Crea el usuario de la base de la aplicación con permisos solo sobre los datos';

    public function handle(): int
    {
        $usuario = (string) $this->option('usuario');
        $contrasena = (string) config('talentcloud.nube.db_password_app', '');

        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $usuario) !== 1) {
            $this->error('Nombre de usuario no válido.');

            return self::FAILURE;
        }

        if (strlen($contrasena) < 24) {
            $this->error('Falta DB_PASSWORD_APP (al menos 24 caracteres).');

            return self::FAILURE;
        }

        $dueno = (string) DB::selectOne('SELECT current_user AS u')->u;
        $base = (string) DB::selectOne('SELECT current_database() AS b')->b;
        $clave = DB::getPdo()->quote($contrasena);

        DB::transaction(function () use ($usuario, $dueno, $base, $clave) {
            $existe = DB::selectOne('SELECT 1 AS e FROM pg_roles WHERE rolname = ?', [$usuario]) !== null;

            // La contraseña va citada por PDO y nunca se escribe en el registro.
            DB::unprepared($existe
                ? "ALTER ROLE {$usuario} WITH LOGIN PASSWORD {$clave}"
                : "CREATE ROLE {$usuario} WITH LOGIN PASSWORD {$clave} NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT");

            DB::unprepared(implode(";\n", [
                "GRANT CONNECT ON DATABASE \"{$base}\" TO {$usuario}",
                "GRANT USAGE ON SCHEMA public TO {$usuario}",
                "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$usuario}",
                "GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA public TO {$usuario}",
                "ALTER DEFAULT PRIVILEGES FOR ROLE {$dueno} IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$usuario}",
                "ALTER DEFAULT PRIVILEGES FOR ROLE {$dueno} IN SCHEMA public GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO {$usuario}",
            ]));
        });

        $this->info("Usuario {$usuario} listo: solo datos (dueño del esquema: {$dueno}).");

        return self::SUCCESS;
    }
}
