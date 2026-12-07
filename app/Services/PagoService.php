<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class PagoService
{
    public const ENVIO = 10000;
    public const METODOS = ['tarjeta', 'nequi', 'pse'];

    public function verificarEntorno(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403, 'Los pagos simulados solo están disponibles en pruebas.');
    }

    public function procesarPago(Orden $orden, string $intento, bool $movil = true): Orden
    {
        $this->verificarEntorno();

        return DB::transaction(function () use ($orden, $intento, $movil) {
            $orden = Orden::whereKey($orden->id)->lockForUpdate()->firstOrFail();
            abort_unless(($orden->usuario_id !== null) === $movil, 404);

            $anterior = DB::table('intentos_pago')->where('orden_id', $orden->id)->where('intento', $intento)->first();
            if ($anterior || $orden->estado_pago === 'aprobado') {
                return $orden;
            }

            abort_if(! $movil && $orden->estado_pago !== 'pendiente', 409, 'Esta orden no se puede confirmar.');
            $resultado = $movil ? config('pagos.resultado_simulado') : 'aprobado';
            abort_unless(in_array($resultado, ['aprobado', 'pendiente', 'rechazado'], true), 503, 'Configuración de simulación inválida.');
            abort_unless(in_array($orden->metodo_pago, self::METODOS, true), 409, 'Método de pago inválido.');

            if ($resultado === 'aprobado') {
                $items = $orden->items()->get()->sortBy('producto_id');
                foreach ($items as $item) {
                    $producto = Producto::whereKey($item->producto_id)->lockForUpdate()->first();
                    abort_unless($producto && $producto->activo && (int) $producto->precio === $item->precio
                        && ($producto->stock === null || $producto->stock >= $item->cantidad), 409, 'Cambió el precio o la disponibilidad del pedido.');
                    if ($producto->stock !== null) {
                        $producto->decrement('stock', $item->cantidad);
                    }
                }
            }

            DB::table('intentos_pago')->insert([
                'orden_id' => $orden->id, 'intento' => $intento, 'metodo' => $orden->metodo_pago,
                'resultado' => $resultado, 'total' => $orden->total, 'created_at' => now(),
            ]);
            $orden->estado_pago = $resultado;
            if ($resultado === 'aprobado') {
                $orden->estado = 'confirmada';
                $orden->fecha_pago = now();
            }
            $orden->save();
            if ($movil) NotificacionesPedido::registrar($orden, 'pago', 'Pago simulado '.$resultado);

            return $orden;
        }, 3);
    }
}
