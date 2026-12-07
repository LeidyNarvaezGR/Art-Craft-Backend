<?php

namespace App\Http\Controllers;

use App\Models\CuentaWeb;
use App\Services\BrevoService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RecuperacionClaveController extends Controller
{
    // Enviar enlace de recuperación
    public function enviarEnlace(Request $request)
{
    $datos = $request->validate([
        'email' => 'required|email|max:255',
        'rol' => 'required|in:cliente,artesano,admin',
    ]);

    Password::broker('cuentas_web')->sendResetLink(
        $datos,
        function (CuentaWeb $usuario, string $token) {

            $url = rtrim(config('recuperacion.frontend_url'), '/')
                . '/' . $usuario->rol
                . '/restablecer-clave/'
                . rawurlencode($token)
                . '?' . http_build_query([
                    'email' => $usuario->email
                ]);

            $nombre = e($usuario->name);
            $enlace = e($url);

            $contenido = '
                <div style="background:#f8ead4;padding:30px;font-family:Arial,sans-serif;">

                    <div style="max-width:550px;margin:auto;background:#fffdf7;border-radius:15px;overflow:hidden;">

                        <div style="background:#432819;padding:25px;text-align:center;">

                            <h1 style="color:#f3dca9;margin:0;">
                                ART CRAFT
                            </h1>

                            <p style="color:#e5c58d;">
                                Manos que crean, historias que inspiran
                            </p>

                        </div>

                        <div style="padding:30px;color:#432819;">

                            <h2>Recuperación de contraseña</h2>

                            <p>Hola, '.$nombre.'.</p>

                            <p>
                                Recibimos una solicitud para recuperar
                                la contraseña de tu cuenta de ArtCraft.
                            </p>

                            <div style="text-align:center;margin:30px 0;">

                                <a href="'.$enlace.'"
                                   style="background:#432819;color:#ffffff;padding:15px 25px;border-radius:10px;text-decoration:none;display:inline-block;">

                                    Restablecer contraseña

                                </a>

                            </div>

                            <p>
                                Este enlace estará disponible
                                durante 60 minutos.
                            </p>

                            <p>
                                Si no solicitaste este cambio,
                                puedes ignorar este correo.
                            </p>

                            <p>Atentamente,<br>Equipo ART CRAFT.</p>

                        </div>

                        <div style="background:#432819;color:#f3dca9;text-align:center;padding:15px;">

                            ART CRAFT - Todos los derechos reservados.

                        </div>

                    </div>

                </div>
            ';

            app(BrevoService::class)->enviarCorreo(
                $usuario->email,
                'Recuperación de contraseña - ART CRAFT',
                $contenido
            );
        }
    );

    return response()->json([
        'message' => 'Si el correo está registrado, recibirás un enlace de recuperación.'
    ]);
}   

    // Restablecer la contraseña
    public function restablecer(Request $request)
    {
        $datos = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'rol' => 'required|in:cliente,artesano,admin',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);

        $estado = Password::broker('cuentas_web')->reset(
            $datos,
            function (CuentaWeb $usuario, string $password) {

                $usuario->forceFill([
                    'password' => Hash::make($password),
                ]);

                $usuario->setRememberToken(Str::random(60));

                $usuario->save();

                event(new PasswordReset($usuario));
            }
        );
        \Illuminate\Support\Facades\Log::info(
           'Resultado recuperacion ArtCraft',
            ['estado' => $estado]
         );
        if ($estado === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Contraseña actualizada correctamente.'
            ], 200);
        }

        return response()->json([
            'message' => 'El enlace de recuperación es inválido o ha expirado.'
        ], 422);
    }
}