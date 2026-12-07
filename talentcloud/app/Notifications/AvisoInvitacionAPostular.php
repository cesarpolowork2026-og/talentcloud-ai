<?php

namespace App\Notifications;

use App\Notifications\Concerns\CanalesSegunPreferencia;
use App\Support\TextoDeCorreo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Una empresa invitó al postulante a postular («Buscar talento»). Lleva datos, no modelos.
 */
class AvisoInvitacionAPostular extends Notification implements ShouldQueue
{
    use CanalesSegunPreferencia, Queueable;

    public function __construct(
        public readonly string $vacante,
        public readonly string $empresa,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function texto(): string
    {
        return "{$this->empresa} te invita a postular a {$this->vacante}: tu CV encaja con la vacante.";
    }

    /** @return array{texto: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['texto' => $this->texto(), 'url' => $this->url];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Una empresa te invita a postular')
            ->greeting('¡Hola!')
            ->line(TextoDeCorreo::literal($this->texto()))
            ->line('La empresa no conoce tu nombre: solo vio tu titular y lo que cumples. Si postulas, verá tu CV. Tú decides.')
            ->action('Ver la vacante', $this->url)
            ->line('Puedes dejar de aparecer en las búsquedas desde «Mi perfil».');
    }
}
