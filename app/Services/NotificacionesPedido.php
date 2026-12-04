<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\User;
use Illuminate\Support\Str;

class NotificacionesPedido
{
    public static function registrar(Orden $orden, string $tipo, string $titulo): void
    {
        if ($orden->usuario_id === null) return;

        $ids = $orden->items()->whereNotNull('artesano_id')->pluck('artesano_id')->push($orden->usuario_id)->unique();
        foreach (User::whereKey($ids->all())->whereIn('rol', ['cliente', 'artesano'])->get() as $usuario) {
            $usuario->notifications()->create([
                'id' => Str::uuid()->toString(), 'type' => $tipo,
                'data' => ['titulo' => $titulo, 'referencia' => $orden->referencia,
                    'pedido_id' => $usuario->id === $orden->usuario_id ? $orden->id : null],
            ]);
        }
    }
}
