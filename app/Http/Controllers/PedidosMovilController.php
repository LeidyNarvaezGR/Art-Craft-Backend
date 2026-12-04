<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use App\Models\OrdenItem;
use App\Services\CheckoutMovil;
use App\Services\PagoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PedidosMovilController extends Controller
{
    public function __construct(private CheckoutMovil $checkout, private PagoService $pagos) {}

    public function cotizar(Request $request)
    {
        $this->pagos->verificarEntorno();
        $datos = $request->validate([
            'productos' => 'required|array|min:1|max:50',
            'productos.*.id' => 'required|integer|min:1|distinct',
            'productos.*.cantidad' => 'required|integer|min:1|max:99',
            'entrega' => 'required|array:telefono,direccion,ciudad',
            ...DireccionesMovilController::reglas('entrega.'),
        ]);

        return response()->json($this->checkout->cotizar($request->user(), $datos), 201);
    }

    public function crear(Request $request)
    {
        $this->pagos->verificarEntorno();
        $datos = $request->validate([
            'cotizacion_id' => 'required|uuid', 'intento_compra' => 'required|uuid',
            'metodo_pago' => ['required', Rule::in(PagoService::METODOS)],
        ]);
        try {
            [$orden, $nueva] = $this->checkout->crear($request->user(), $datos);
        } catch (UniqueConstraintViolationException) {
            // La transacción concurrente ya terminó. Releer para aplicar la misma regla de idempotencia.
            [$orden, $nueva] = $this->checkout->crear($request->user(), $datos);
        }

        return response()->json($this->detalle($orden), $nueva ? 201 : 200);
    }

    public function pago(Request $request, int $id)
    {
        $datos = $request->validate(['intento_pago' => 'required|uuid', 'resultado' => 'prohibited']);
        $orden = $this->pagos->procesarPago($this->propia($request, $id), $datos['intento_pago']);

        return $this->detalle($orden);
    }

    public function index(Request $request)
    {
        return Orden::where('usuario_id', $request->user()->id)->latest('id')->paginate(20)
            ->through(fn (Orden $orden) => $this->detalle($orden, false));
    }

    public function show(Request $request, int $id)
    {
        return $this->detalle($this->propia($request, $id));
    }

    public function ventas(Request $request)
    {
        return OrdenItem::where('artesano_id', $request->user()->id)
            ->whereHas('orden', fn ($query) => $query->where('estado_pago', 'aprobado'))
            ->with('orden:id,referencia,moneda,estado,estado_pago,fecha_pago')
            ->latest('id')->paginate(20)->through(fn (OrdenItem $item) => [
                'orden_id' => $item->orden->id, 'estado_pago' => $item->orden->estado_pago,
                'referencia' => $item->orden->referencia, 'fecha_pago' => $item->orden->fecha_pago,
                'estado_pedido' => $item->orden->estado, 'moneda' => $item->orden->moneda,
                'producto' => $item->nombre, 'cantidad' => $item->cantidad,
                'precio_unitario' => $item->precio, 'importe' => $item->subtotal,
            ]);
    }

    public function adminIndex(Request $request)
    {
        $filtros = $request->validate([
            'q' => 'nullable|string|max:100',
            'estado' => 'nullable|in:pendiente,confirmada,en_preparacion,enviado,entregado',
            'estado_pago' => 'nullable|in:pendiente,aprobado,rechazado',
        ]);

        return Orden::with('items')->when($filtros['q'] ?? null, fn ($query, $texto) =>
            $query->where(function ($q) use ($texto) {
                $q->whereLike('referencia', '%'.$texto.'%')->orWhereLike('nombre_cliente', '%'.$texto.'%')
                    ->orWhereLike('email', '%'.$texto.'%');
                if (ctype_digit($texto)) {
                    $q->orWhere('id', $texto);
                }
            }))
            ->when($filtros['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
            ->when($filtros['estado_pago'] ?? null, fn ($query, $estado) => $query->where('estado_pago', $estado))
            ->latest('id')->paginate(20)->through(fn (Orden $orden) => $this->detalle($orden));
    }

    public function adminShow(int $id): array
    {
        $orden = Orden::with('items')->findOrFail($id);
        $artesanos = \App\Models\User::whereIn('id', $orden->items->pluck('artesano_id')->filter()->unique())
            ->pluck('name', 'id');
        $resultado = $this->detalle($orden);
        $resultado['entrega']['email'] = $orden->email;
        $resultado['productos'] = $orden->items->map(fn (OrdenItem $item) =>
            $item->only(['producto_id', 'nombre', 'cantidad', 'precio', 'subtotal', 'artesano_id'])
                + ['artesano' => $artesanos->get($item->artesano_id)]);

        return $resultado;
    }

    public function adminEstado(Request $request, int $id)
    {
        $estado = $request->validate(['estado' => 'required|in:en_preparacion,enviado,entregado'])['estado'];
        $siguiente = ['confirmada' => 'en_preparacion', 'en_preparacion' => 'enviado', 'enviado' => 'entregado'];

        return DB::transaction(function () use ($estado, $siguiente, $id) {
            $orden = Orden::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($orden->estado_pago === 'aprobado', 409, 'El pago sigue sin aprobarse.');
            if ($orden->estado !== $estado) {
                abort_unless(($siguiente[$orden->estado] ?? null) === $estado, 409, 'Transición de entrega inválida.');
                $orden->update(['estado' => $estado]);
                $titulo = match ($estado) {
                    'en_preparacion' => 'Pedido en preparación',
                    'enviado' => 'Pedido enviado',
                    'entregado' => 'Pedido entregado',
                };
                \App\Services\NotificacionesPedido::registrar($orden, 'entrega', $titulo);
            }

            return $this->detalle($orden);
        });
    }

    private function propia(Request $request, int $id): Orden
    {
        return Orden::where('usuario_id', $request->user()->id)->findOrFail($id);
    }

    private function detalle(Orden $orden, bool $incluirItems = true): array
    {
        $datos = [
            'id' => $orden->id, 'referencia' => $orden->referencia, 'fecha' => $orden->created_at,
            'subtotal' => $orden->subtotal, 'envio' => $orden->envio, 'total' => $orden->total,
            'moneda' => $orden->moneda, 'estado_pago' => $orden->estado_pago,
            'estado_pedido' => $orden->estado, 'metodo_pago' => $orden->metodo_pago,
            'fecha_pago' => $orden->fecha_pago, 'simulado' => true,
        ];
        if ($incluirItems) {
            $datos['entrega'] = $orden->only(['nombre_cliente', 'direccion', 'ciudad', 'telefono']);
            $datos['productos'] = $orden->loadMissing('items')->items->map(
                fn (OrdenItem $item) => $item->only(['producto_id', 'nombre', 'cantidad', 'precio', 'subtotal'])
            );
        }

        return $datos;
    }
}
