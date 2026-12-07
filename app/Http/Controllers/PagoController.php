<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use App\Models\Producto;
use App\Services\PagoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PagoController extends Controller
{
    public function __construct(private PagoService $pagos) {}

    public function crear(Request $request)
    {
        $this->pagos->verificarEntorno();

        $datos = $request->validate([
            'nombre' => 'required|string|max:150',
            'email' => 'required|email|max:255',
            'telefono' => 'required|string|max:30',
            'direccion' => 'required|string|max:255',
            'ciudad' => 'required|string|max:100',
            'metodo_pago' => 'required|in:tarjeta,nequi,pse',
            'escenario' => 'sometimes|required|in:aprobado,rechazado,pendiente',
            'intento_compra' => 'required|uuid',
            'productos' => 'required|array|min:1',
            'productos.*.id' => 'required|integer|distinct|exists:productos,id',
            'productos.*.cantidad' => 'required|integer|min:1|max:100',
        ]);
      
        // La simulación nueva requiere la clave interna del frontend.
        $esSimulacion = isset($datos['escenario']);
        if ($esSimulacion) {
            $clave = config('services.artcraft_demo.key');
            abort_unless(is_string($clave) && trim($clave) !== '' &&
                hash_equals($clave, (string) $request->header('X-Artcraft-Demo-Key')),
                403, 'No autorizado.');
        }
        $estadoPago = $datos['escenario'] ?? 'pendiente';

        // Revisar si este intento de compra ya fue registrado.
        $ordenExistente = Orden::where(
            'intento_compra',
            $datos['intento_compra']
        )->first();

        if ($ordenExistente) {
            abort_unless($ordenExistente->usuario_id === null &&
                $ordenExistente->email === $datos['email'], 409,
                'La orden no coincide con el intento de compra.');
            abort_unless($ordenExistente->metodo_pago === $datos['metodo_pago'],
                409, 'El método de pago no coincide con la orden.');
            if ($esSimulacion) {
                abort_unless(str_starts_with($ordenExistente->referencia, 'SIM-') &&
                    $ordenExistente->estado_pago === $estadoPago,
                    409, 'El escenario no coincide con la orden registrada.');
            }
            return response()->json([
                'success' => true,
                'mensaje' => 'Esta compra ya estaba registrada.',
                'orden_id' => $ordenExistente->id,
                'referencia' => $ordenExistente->referencia,
                'total' => $ordenExistente->total,
                'estado_pago' => $ordenExistente->estado_pago,
            ], 200);
        }

        $ids = collect($datos['productos'])->pluck('id');

        $productos = Producto::whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $subtotal = 0;
        $detalles = [];

        foreach ($datos['productos'] as $item) {
            $producto = $productos->get($item['id']);

            if (! $producto) {
                throw ValidationException::withMessages([
                    'productos' => 'Uno de los productos no existe.',
                ]);
            }

            $cantidad = (int) $item['cantidad'];
            $precio = (int) $producto->precio;
            $totalItem = $precio * $cantidad;

            $subtotal += $totalItem;

            $detalles[] = [
                'producto_id' => $producto->id,
                'artesano_id' => $producto->artesano_id,
                'nombre' => $producto->nombre,
                'precio' => $precio,
                'cantidad' => $cantidad,
                'subtotal' => $totalItem,
            ];
        }

        $envio = PagoService::ENVIO;
        $total = $subtotal + $envio;

        $orden = DB::transaction(function () use (
            $datos,
            $subtotal,
            $envio,
            $total,
            $detalles,
            $esSimulacion,
            $estadoPago
        ) {
            $orden = Orden::create([
                'intento_compra' => $datos['intento_compra'],
                'usuario_id' => null,
                'nombre_cliente' => $datos['nombre'],
                'email' => $datos['email'],
                'telefono' => $datos['telefono'],
                'direccion' => $datos['direccion'],
                'ciudad' => $datos['ciudad'],
                'referencia' => ($esSimulacion ? 'SIM-' : 'ART-') . Str::uuid(),
                'subtotal' => $subtotal,
                'envio' => $envio,
                'total' => $total,
                'moneda' => 'COP',
                'estado' => $estadoPago,
                'metodo_pago' => $datos['metodo_pago'],
                'estado_pago' => $estadoPago,
                'fecha_pago' => $estadoPago === 'aprobado' ? now() : null,
            ]);

            $orden->items()->createMany($detalles);

            return $orden->load('items');
        });

        return response()->json([
            'success' => true,
            'mensaje' => 'Orden de prueba creada correctamente.',
            'orden_id' => $orden->id,
            'referencia' => $orden->referencia,
            'total' => $orden->total,
            'estado_pago' => $orden->estado_pago,
        ], 201);
    }


    public function confirmarSimulado(Request $request)
    {
        $this->pagos->verificarEntorno();

        $clave = config('services.artcraft_demo.key');
        abort_unless(is_string($clave) && trim($clave) !== '' &&
            hash_equals($clave, (string) $request->header('X-Artcraft-Demo-Key')),
            403, 'No autorizado.');

        $datos = $request->validate([
            'orden_id' => 'required|integer|exists:ordenes,id',
            'referencia' => 'required|string',
        ]);

        $orden = DB::transaction(function () use ($datos) {
            $orden = Orden::whereNull('usuario_id')
                ->whereKey($datos['orden_id'])
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($orden->referencia === $datos['referencia'],
                409, 'La referencia de la orden no coincide.');

            // No modificar el resultado de una orden del simulador nuevo
            // ni confirmar órdenes de métodos externos o antiguos no admitidos.
            abort_if(! in_array($orden->metodo_pago, ['tarjeta', 'nequi', 'pse'], true) ||
                str_starts_with($orden->referencia, 'SIM-'),
                422, 'Esta orden no se confirma con el simulador anterior.');

            if ($orden->estado_pago === 'aprobado') {
                return $orden;
            }

            abort_unless($orden->estado_pago === 'pendiente',
                409, 'Esta orden no se puede confirmar.');

            // Mantener el procesamiento compartido incorporado por el equipo.
            return $this->pagos->procesarPago(
                $orden,
                $orden->intento_compra ?? (string) Str::uuid(),
                false
            );
        });

        return response()->json([
            'success' => true,
            'mensaje' => 'Resultado de pago de demostración: ' . $orden->estado_pago,
            'orden_id' => $orden->id,
            'referencia' => $orden->referencia,
            'estado_pago' => $orden->estado_pago,
            'total' => $orden->total,
        ]);
    }
}
