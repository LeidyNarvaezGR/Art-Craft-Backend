<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class BrevoService
{
    public function enviarCorreo(
        string $correo,
        string $asunto,
        string $contenido
    ): array {

        $respuesta = Http::withHeaders([
            'api-key' => config('services.brevo.api_key'),
            'accept' => 'application/json',
        ])
        ->asJson()
        ->timeout(20)
        ->post(
            rtrim(config('services.brevo.url'), '/').'/smtp/email',
            [
                'sender' => [
                    'name' => config('services.brevo.sender_name'),
                    'email' => config('services.brevo.sender_email'),
                ],

                'to' => [
                    [
                        'email' => $correo,
                    ],
                ],

                'subject' => $asunto,

                'htmlContent' => $contenido,
            ]
        );

        if (!$respuesta->successful()) {

            throw new RuntimeException(
                'Error al enviar correo mediante Brevo. HTTP '
                . $respuesta->status()
                . ' - '
                . $respuesta->json('code', 'Error desconocido')
            );
        }

        return $respuesta->json();
    }
}