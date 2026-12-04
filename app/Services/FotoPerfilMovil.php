<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class FotoPerfilMovil
{
    public function subir(UploadedFile $archivo): array
    {
        if (app()->environment('local', 'testing')) {
            $ruta = $archivo->store('fotos-perfil', 'local');
            abort_unless(is_string($ruta), 503, 'No se pudo guardar la foto.');
            return ['foto_perfil' => $ruta, 'foto_formato' => null];
        }

        $foto = app(CloudinaryService::class)->subirImagen($archivo, 'artcraft/perfiles', 'private');
        abort_unless($foto && ! empty($foto['format']), 503, 'No se pudo guardar la foto.');
        return ['foto_perfil' => $foto['public_id'], 'foto_formato' => $foto['format']];
    }

    public function url(User $usuario): ?string
    {
        if (! $usuario->foto_perfil) return null;
        if ($usuario->foto_formato) {
            return app(CloudinaryService::class)->urlFotoPrivada($usuario->foto_perfil, $usuario->foto_formato);
        }
        if (! app()->environment('local', 'testing')) return null;

        return URL::temporarySignedRoute('movil.foto-privada', now()->addMinutes(10), [
            'usuario' => $usuario->id, 'archivo' => basename($usuario->foto_perfil),
        ]);
    }

    public function limpiar(?string $referencia, ?string $formato): void
    {
        if (! $referencia) return;
        if ($formato) {
            if (! app()->environment('local', 'testing')) app(CloudinaryService::class)->eliminarImagen($referencia, 'private');
            return;
        }
        Storage::disk('local')->delete($referencia);
    }
}
