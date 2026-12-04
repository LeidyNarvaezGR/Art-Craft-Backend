<?php

namespace App\Http\Controllers;

use App\Support\Notificaciones;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\CloudinaryService;

class ContenidoController extends Controller
{
    public function blog(): View
    {
        return view('blog');
    }

    public function contacto(): View
    {
        return view('contacto');
    }

    public function sobreNosotros(): View
    {
        return view('sobre-nosotros');
    }

    public function enviarMensaje(Request $request): RedirectResponse
    {
        $request->validate([
            'nombre' => 'required|string|max:120',
            'email' => 'required|email',
            'mensaje' => 'required|string',
        ]);

        Notificaciones::registrar(
            'mensaje',
            'Mensaje enviado',
            'Recibimos tu mensaje. Te responderemos a '.$request->input('email').'.',
            route('contacto')
        );

        return back()->with('mensaje', 'Mensaje enviado (demo). Gracias por escribirnos.');
    }
    public function imagenes(CloudinaryService $cloudinary)
{
    $imagenes = [];

    foreach (config('imagenes', []) as $nombre => $publicId) {
        $imagenes[$nombre] = $cloudinary->obtenerUrl($publicId);
    }

    return response()->json($imagenes);
}
}
