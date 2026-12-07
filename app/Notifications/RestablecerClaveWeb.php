<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class RestablecerClaveWeb extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $rol = $notifiable->rol;

        $url = rtrim(config('recuperacion.frontend_url'), '/')
            . '/' . $rol
            . '/restablecer-clave/'
            . rawurlencode($this->token)
            . '?' . http_build_query([
                'email' => $notifiable->getEmailForPasswordReset()
            ]);

        return (new MailMessage)
            ->subject('Recuperación de contraseña - ART CRAFT')
            ->greeting('Hola, ' . $notifiable->name)
            ->line('Recibimos una solicitud para recuperar tu contraseña de ArtCraft.')
            ->action('Restablecer contraseña', $url)
            ->line('Este enlace estará disponible durante 60 minutos.')
            ->line('Si no solicitaste este cambio, puedes ignorar este correo.')
            ->salutation('Atentamente, equipo ART CRAFT');
    }
}