<?php

namespace App\Http\Controllers;

use App\Services\CloudinaryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ArtesanoController extends Controller
{
    public function __construct(
        private CloudinaryService $cloudinary,
    ) {
    }

    public function perfil(): View
    {
        $usuario = session('usuario');
        $esArtesano = is_array($usuario) && ($usuario['rol'] ?? 'cliente') === 'artesano';

        return view('perfil-artesano', [
            'esArtesano' => $esArtesano,
            'nombre' => $esArtesano ? $usuario['nombre'] : 'María Gómez',
            'email' => $esArtesano ? ($usuario['email'] ?? null) : null,
        ]);
    }

    public function subirProducto(): View
    {
        return view('subir-producto', [
            'cloudinaryConfigurado' => $this->cloudinary->estaConfigurado(),
        ]);
    }

    public function guardarProducto(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'categoria' => ['required', 'string', 'max:60'],
            'precio' => ['required', 'integer', 'min:1'],
            'descripcion' => ['required', 'string', 'max:1000'],
            'imagen' => ['required', 'file', 'image', 'max:4096'],
        ]);

        if (!$this->cloudinary->estaConfigurado()) {
            return back()->withInput()
                ->withErrors(['imagen' => 'Cloudinary no está configurado.']);
        }

        $archivo = $request->file('imagen');

        $subida = $this->cloudinary->subirImagen(
            $archivo,
            'artcraft/productos'
        );

        if (
            !$subida ||
            empty($subida['secure_url']) ||
            empty($subida['public_id'])
        ) {
            return back()->withInput()
                ->withErrors(['imagen' => 'No se pudo subir la imagen a Cloudinary.']);
        }

        $url = config('services.artcraft.api_url');
        $token = config('services.artcraft.api_token');

        if (!$url || !$token) {
            return back()->withInput()
                ->withErrors(['producto' => 'La conexión con Railway no está configurada.']);
        }

        try {
            $respuesta = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->post(
                    rtrim($url, '/') . '/api/productos/remoto',
                    [
                        'nombre' => $datos['nombre'],
                        'categoria' => $datos['categoria'],
                        'precio' => (int) $datos['precio'],
                        'descripcion' => $datos['descripcion'],
                        'imagen' => $archivo->getClientOriginalName(),
                        'cloudinary_public_id' => $subida['public_id'],
                        'cloudinary_imagen_url' => $subida['secure_url'],
                    ]
                );
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            return back()->withInput()
                ->withErrors(['producto' => 'No se pudo conectar con Railway. Intenta nuevamente.']);
        }

        if (!$respuesta->successful()) {
            return back()->withInput()
                ->withErrors([
                    'producto' => 'Railway rechazó el producto. Código HTTP: ' . $respuesta->status(),
                ]);
        }

        return back()->with(
            'mensaje',
            'Producto ' . $datos['nombre'] . ' registrado correctamente en Railway.'
        );
    }
}