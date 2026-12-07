<?php

namespace App\Notifications;

use App\Notifications\Concerns\CanalesSegunPreferencia;
use App\Support\TextoDeCorreo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Se publicó una vacante donde el CV del postulante encaja alto. Lleva datos, no modelos (en el worker no hay
 * contexto de empresa).
 */
class AvisoVacanteParaTi extends Notification implements ShouldQueue
{
    use CanalesSegunPreferencia, Queueable;

    public function __construct(
        public readonly string $vacante,
        public readonly string $empresa,
        public readonly int $porcentaje,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function texto(): string
    {
        return "Nueva vacante donde encajas: {$this->vacante} en {$this->empresa} (encaje {$this->porcentaje} %).";
    }

    /** @return array{texto: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['texto' => $this->texto(), 'url' => $this->url];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Una vacante nueva encaja con tu CV')
            ->greeting('¡Hola!')
            ->line(TextoDeCorreo::literal($this->texto()))
            ->line('La IA comparó tu CV con los requisitos: entra para ver qué cumples y postular en un clic. Tú decides.')
            ->action('Ver la vacante', $this->url);
    }
}
