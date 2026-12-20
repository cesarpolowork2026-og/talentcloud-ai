<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Mantenimiento: sin esto, estas tablas crecen para siempre. Ninguna borra datos de negocio, salvo la depuración
 * por plazo de conservación de abajo. En producción hace falta ejecutar `php artisan schedule:run` cada minuto
 * (Cloud Scheduler o cron). Con varias máquinas, `onOneServer()` (bloqueo en la caché compartida, la base) evita
 * que una tarea corra dos veces.
 */
Schedule::command('auth:clear-resets')->dailyAt('03:00')->withoutOverlapping()->onOneServer();       // tokens de restablecer contraseña vencidos
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:10')->withoutOverlapping()->onOneServer(); // trabajos fallidos de hace más de 30 días
Schedule::command('talentcloud:limpiar-invitaciones')->dailyAt('03:20')->withoutOverlapping()->onOneServer();

// Plazo de conservación (política de privacidad): candidatos registrados sin cuenta y sin actividad hace más de
// talentcloud.retencion.meses_sin_cuenta meses. Es la única tarea que borra datos de negocio, y lo hace porque la
// política lo promete.
Schedule::command('talentcloud:depurar-candidatos-sin-cuenta')->dailyAt('03:30')->withoutOverlapping()->onOneServer();

// Avisos a las empresas: un plan asignado a mano que vence pronto (o venció hace poco) se avisa una sola vez por vencimiento.
Schedule::command('talentcloud:avisar-vencimientos')->dailyAt('09:00')->withoutOverlapping()->onOneServer();

// Tras una caída de la IA: lo que quedó con el análisis básico se rehace solo, por tandas y con la cola de IA vacía.
Schedule::command('talentcloud:recuperar-ia')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Profundidad de las colas, una línea por minuto: en la nube, una métrica basada en registros la lee para alertar si
// los trabajos se acumulan (los workers no dan abasto o están caídos).
Schedule::call(fn () => Log::info('Profundidad de las colas', [
    'ia' => Queue::size('ia'),
    'default' => Queue::size('default'),
]))->everyMinute()->name('profundidad-de-colas')->onOneServer();
