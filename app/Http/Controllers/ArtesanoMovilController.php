<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Services\ImagenArtesano;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArtesanoMovilController extends Controller
{
    public function __construct(private ImagenArtesano $imagenes) {}

    private function productos(Request $request)
    {
        return Producto::where('artesano_id', $request->user()->id);
    }

    private function ventasAprobadas(Request $request)
    {
        return OrdenItem::where('artesano_id', $request->user()->id)
            ->whereHas('orden', fn ($query) => $query->where('estado_pago', 'aprobado'));
    }

    private function pedidosPropios(Request $request)
    {
        return Orden::whereHas('items', fn ($query) => $query->where('artesano_id', $request->user()->id));
    }

    public function dashboard(Request $request)
    {
        $productos = $this->productos($request);
        $ventas = $this->ventasAprobadas($request);

        return [
            'publicados' => (clone $productos)->count(), 'activos' => (clone $productos)->where('activo', true)->count(),
            'inactivos' => (clone $productos)->where('activo', false)->count(),
            'pocas_existencias' => (clone $productos)->where('activo', true)->whereBetween('stock', [0, 5])->count(),
            'pedidos' => $this->pedidosPropios($request)->count(),
            'ventas_aprobadas' => (clone $ventas)->distinct()->count('orden_id'),
            'ingresos' => (int) (clone $ventas)->sum('subtotal'),
            'recientes' => (clone $ventas)->with('orden')->latest('id')->limit(5)->get()->map(fn ($item) => $this->linea($item) + [
                'referencia' => $item->orden->referencia, 'fecha_pago' => $item->orden->fecha_pago,
            ]),
            'mas_vendidos' => $ventas->selectRaw('producto_id, nombre, SUM(cantidad) as unidades')
                ->groupBy('producto_id', 'nombre')->orderByDesc('unidades')->limit(5)->get(),
        ];
    }

    public function index(Request $request)
    {
        return $this->productos($request)->latest('id')->paginate(20)->through($this->producto(...));
    }

    public function categorias()
    {
        return Producto::query()->select('categoria')->distinct()->orderBy('categoria')->pluck('categoria')
            ->merge(['Bisutería', 'Cerámica', 'Madera', 'Máscaras', 'Mochilas'])->unique()->sort()->values();
    }

    public function crear(Request $request)
    {
        $datos = $this->validarProducto($request, true);
        $foto = $this->imagenes->guardar($datos['imagen']);
        unset($datos['imagen']);
        $producto = Producto::create($datos + $foto + [
            'artesano_id' => $request->user()->id, 'ruta_detalle' => 'mostrar-producto', 'destacado' => false,
        ]);

        return response()->json($this->producto($producto), 201);
    }

    public function editar(Request $request, int $id)
    {
        $producto = $this->productos($request)->findOrFail($id);
        $datos = $this->validarProducto($request, false);
        if (isset($datos['imagen'])) {
            $foto = $this->imagenes->guardar($datos['imagen']);
            unset($datos['imagen']);
            $datos += $foto;
        }
        $producto->update($datos);

        return $this->producto($producto);
    }

    public function desactivar(Request $request, int $id)
    {
        $producto = $this->productos($request)->findOrFail($id);
        $producto->update(['activo' => false]);

        return $this->producto($producto);
    }

    public function pedidos(Request $request)
    {
        return $this->pedidosPropios($request)->with(['items' => fn ($query) => $query->where('artesano_id', $request->user()->id)])
            ->latest('id')->paginate(20)->through(fn (Orden $orden) => [
                'id' => $orden->id, 'referencia' => $orden->referencia, 'fecha' => $orden->created_at,
                'estado_pago' => $orden->estado_pago, 'estado_pedido' => $orden->estado,
                'moneda' => $orden->moneda, 'productos' => $orden->items->map($this->linea(...)),
                'importe' => $orden->items->sum('subtotal'),
            ]);
    }

    public function perfil(Request $request)
    {
        return $request->user()->only(['id', 'name', 'email', 'negocio']);
    }

    public function actualizarPerfil(Request $request)
    {
        $datos = $request->validate(['name' => 'required|string|max:120', 'negocio' => 'nullable|string|max:120']);
        $request->user()->forceFill($datos)->save();

        return $this->perfil($request);
    }

    public function cambiarClave(Request $request)
    {
        $datos = $request->validate([
            'password_actual' => 'required|string|max:255',
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed',
                static function ($campo, $valor, $error): void {
                    if (strlen($valor) > 72) $error('La contraseña supera el tamaño permitido.');
                }],
        ]);
        $usuario = $request->user();
        $tokenId = $usuario->currentAccessToken()->id;
        DB::transaction(function () use ($usuario, $datos, $tokenId) {
            $actual = $usuario->newQuery()->whereKey($usuario->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($datos['password_actual'], $actual->password)) {
                throw ValidationException::withMessages(['password_actual' => 'La contraseña actual es incorrecta.']);
            }
            $actual->forceFill(['password' => $datos['password']])->save();
            $actual->tokens()->where('id', '!=', $tokenId)->delete();
        });

        return response()->noContent();
    }

    private function validarProducto(Request $request, bool $nuevo): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:120', 'descripcion' => 'required|string|max:1000',
            'categoria' => ['required', Rule::in($this->categorias()->all())],
            'precio' => 'required|integer|min:1|max:100000000',
            'stock' => 'nullable|integer|min:0|max:1000000', 'activo' => 'required|boolean',
            'imagen' => [$nuevo ? 'required' : 'sometimes', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
        ]);
    }

    private function producto(Producto $producto): array
    {
        return $producto->only(['id','nombre','descripcion','categoria','precio','stock','activo'])
            + ['imagen' => $producto->imagen_url];
    }

    private function linea(OrdenItem $item): array
    {
        return ['producto' => $item->nombre, 'cantidad' => $item->cantidad,
            'precio_unitario' => $item->precio, 'importe' => $item->subtotal];
    }
}
