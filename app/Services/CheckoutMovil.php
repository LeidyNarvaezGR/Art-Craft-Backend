<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutMovil
{
    public function cotizar(User $usuario, array $datos): array
    {
        $lineas = $this->lineas($datos['productos']);
        $subtotal = array_sum(array_column($lineas, 'subtotal'));
        $total = $subtotal + PagoService::ENVIO;
        abort_if($total > 4294967295, 422, 'El total supera el importe permitido.');
        $id = (string) Str::uuid();
        $vence = now()->addMinutes(15);
        $resumen = [
            'productos' => $lineas, 'subtotal' => $subtotal, 'envio' => PagoService::ENVIO,
            'total' => $total, 'moneda' => 'COP',
        ];
        DB::table('cotizaciones_moviles')->insert([
            'id' => $id, 'usuario_id' => $usuario->id, 'vence_at' => $vence,
            'datos' => json_encode(['entrega' => $datos['entrega'], 'resumen' => $resumen], JSON_THROW_ON_ERROR),
        ]);

        return $resumen + [
            'cotizacion_id' => $id, 'vence_at' => $vence->toISOString(),
            'metodos' => PagoService::METODOS, 'simulado' => true,
        ];
    }

    public function crear(User $usuario, array $datos): array
    {
        return DB::transaction(function () use ($usuario, $datos) {
            User::whereKey($usuario->id)->lockForUpdate()->firstOrFail();
            $cotizacion = DB::table('cotizaciones_moviles')->where('usuario_id', $usuario->id)
                ->where('id', $datos['cotizacion_id'])->lockForUpdate()->first();
            abort_unless($cotizacion, 404);

            $anterior = Orden::where('intento_compra', $datos['intento_compra'])->first();
            if ($anterior || $cotizacion->orden_id) {
                abort_unless($anterior && $anterior->id === $cotizacion->orden_id
                    && $anterior->metodo_pago === $datos['metodo_pago'], 409, 'El intento ya fue utilizado.');
                return [$anterior, false];
            }

            abort_if(now()->gte($cotizacion->vence_at), 409, 'La cotización venció.');
            $guardado = json_decode($cotizacion->datos, true, 512, JSON_THROW_ON_ERROR);
            $resumen = $guardado['resumen'];
            $lineas = $this->lineas(array_map(fn ($item) => ['id' => $item['producto_id'], 'cantidad' => $item['cantidad']], $resumen['productos']), true);
            abort_unless($lineas === $resumen['productos'], 409, 'Cambió el catálogo. Solicita una nueva cotización.');

            $orden = Orden::create([
                ...$guardado['entrega'], 'usuario_id' => $usuario->id,
                'nombre_cliente' => $usuario->name, 'email' => $usuario->email,
                'referencia' => 'ART-'.Str::uuid(), 'intento_compra' => $datos['intento_compra'],
                'subtotal' => $resumen['subtotal'], 'envio' => $resumen['envio'], 'total' => $resumen['total'],
                'moneda' => 'COP', 'estado' => 'pendiente', 'estado_pago' => 'pendiente',
                'metodo_pago' => $datos['metodo_pago'],
            ]);
            $orden->items()->createMany($lineas);
            NotificacionesPedido::registrar($orden, 'pedido', 'Pedido registrado');
            DB::table('cotizaciones_moviles')->where('id', $cotizacion->id)->update(['orden_id' => $orden->id]);

            return [$orden, true];
        }, 3);
    }

    private function lineas(array $solicitados, bool $bloquear = false): array
    {
        $consulta = Producto::whereIn('id', array_column($solicitados, 'id'))->orderBy('id');
        if ($bloquear) {
            $consulta->lockForUpdate();
        }
        $productos = $consulta->get()->keyBy('id');

        return array_map(function ($item) use ($productos) {
            $producto = $productos->get($item['id']);
            $cantidad = (int) $item['cantidad'];
            abort_unless($producto && $producto->activo && $producto->precio >= 0
                && ($producto->stock === null || $producto->stock >= $cantidad), 409, 'Un producto o cantidad no está disponible.');

            return [
                'producto_id' => $producto->id, 'artesano_id' => $producto->artesano_id === null ? null : (int) $producto->artesano_id,
                'nombre' => $producto->nombre, 'precio' => $producto->precio, 'cantidad' => $cantidad,
                'subtotal' => $producto->precio * $cantidad,
            ];
        }, $solicitados);
    }
}
