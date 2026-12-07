<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ImagenArtesano
{
    public function guardar(UploadedFile $archivo): array
    {
        if (app()->environment('local', 'testing')) {
            $ruta = $archivo->store('imagenes-artesano', 'local');
            abort_unless(is_string($ruta), 503, 'No se pudo guardar la imagen de prueba.');

            return ['imagen' => basename($ruta), 'cloudinary_public_id' => null,
                'cloudinary_imagen_url' => route('api.imagen-artesano', basename($ruta))];
        }

        $imagen = app(CloudinaryService::class)->subirImagen($archivo);
        abort_unless($imagen, 503, 'No se pudo publicar la imagen. Intenta nuevamente.');

        return ['imagen' => $archivo->hashName(), 'cloudinary_public_id' => $imagen['public_id'],
            'cloudinary_imagen_url' => $imagen['secure_url']];
    }

    public function mostrar(string $archivo)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $disco = Storage::disk('local');
        $ruta = 'imagenes-artesano/'.$archivo;
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
