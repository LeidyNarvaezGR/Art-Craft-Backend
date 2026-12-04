<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminMovilController extends Controller
{
    public function dashboard(): array
    {
        $aprobadas = Orden::where('estado_pago', 'aprobado');
        $simuladas = (clone $aprobadas)->whereExists(fn ($query) => $query->selectRaw('1')
            ->from('intentos_pago')->whereColumn('intentos_pago.orden_id', 'ordenes.id')->where('resultado', 'aprobado'));

        return [
            'usuarios' => User::whereIn('rol', ['cliente', 'artesano'])->count(),
            'clientes' => User::where('rol', 'cliente')->count(),
            'artesanos' => User::where('rol', 'artesano')->count(),
            'usuarios_activos' => User::whereIn('rol', ['cliente', 'artesano'])->whereNull('blocked_at')->count(),
            'usuarios_bloqueados' => User::whereIn('rol', ['cliente', 'artesano'])->whereNotNull('blocked_at')->count(),
            'productos' => Producto::count(),
            'productos_activos' => Producto::where('activo', true)->count(),
            'productos_inactivos' => Producto::where('activo', false)->count(),
            'pedidos' => Orden::count(),
            'pedidos_pendientes' => Orden::where('estado', 'pendiente')->count(),
            'pedidos_entregados' => Orden::where('estado', 'entregado')->count(),
            'ventas_aprobadas' => $aprobadas->count(),
            'importe_aprobado' => (int) $aprobadas->sum('total'),
            'importe_simulado' => (int) $simuladas->sum('total'),
            'cobros_reales' => null,
            'ultimos_productos' => Producto::with('artesano:id,name')->latest('id')->limit(5)->get()->map($this->producto(...)),
            'categorias' => Producto::where('activo', true)->selectRaw('categoria, count(*) as productos')->groupBy('categoria')->orderBy('categoria')->get(),
            'actividad' => Orden::query()->latest('updated_at')->latest('id')->limit(8)
                ->get(['id', 'referencia', 'estado', 'estado_pago', 'total', 'updated_at']),
        ];
    }

    public function usuarios(Request $request)
    {
        $filtros = $request->validate(['q' => 'nullable|string|max:120', 'rol' => 'nullable|in:cliente,artesano',
            'estado' => 'nullable|in:activo,bloqueado']);
        $busqueda = $filtros['q'] ?? null;

        return User::whereIn('rol', ['cliente', 'artesano'])->when($busqueda, fn ($query) => $query->where(fn ($q) =>
            $q->whereLike('name', '%'.$busqueda.'%')->orWhereLike('email', '%'.$busqueda.'%')))
            ->when($filtros['rol'] ?? null, fn ($query, $rol) => $query->where('rol', $rol))
            ->when(($filtros['estado'] ?? null) === 'activo', fn ($query) => $query->whereNull('blocked_at'))
            ->when(($filtros['estado'] ?? null) === 'bloqueado', fn ($query) => $query->whereNotNull('blocked_at'))
            ->latest('id')->paginate(20)->through($this->usuario(...));
    }

    public function detalleUsuario(int $id): array
    {
        return $this->usuario(User::whereIn('rol', ['cliente', 'artesano'])->findOrFail($id));
    }

    public function estadoUsuario(Request $request, int $id): array
    {
        $bloqueado = $request->validate(['bloqueado' => 'required|boolean'])['bloqueado'];

        return DB::transaction(function () use ($request, $id, $bloqueado) {
            $actual = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actual->rol === 'admin' && $actual->canAccessMobile(), 403);
            abort_if($id === $actual->id, 409, 'No puedes modificar el bloqueo de tu propia cuenta.');
            $objetivo = User::whereIn('rol', ['cliente', 'artesano'])->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($bloqueado) {
                $objetivo->forceFill(['blocked_at' => $objetivo->blocked_at ?? now()])->save();
                $objetivo->tokens()->delete();
            } else {
                $objetivo->forceFill(['blocked_at' => null])->save();
            }

            return $this->usuario($objetivo);
        }, 3);
    }

    public function productos(Request $request)
    {
        $filtros = $request->validate(['q' => 'nullable|string|max:120', 'categoria' => 'nullable|string|max:60',
            'activo' => 'nullable|boolean', 'destacado' => 'nullable|boolean']);

        return Producto::query()->with('artesano:id,name')
            ->when($filtros['q'] ?? null, fn ($q, $texto) => $q->whereLike('nombre', '%'.$texto.'%'))
            ->when($filtros['categoria'] ?? null, fn ($q, $categoria) => $q->where('categoria', $categoria))
            ->when(isset($filtros['activo']), fn ($q) => $q->where('activo', $filtros['activo']))
            ->when(isset($filtros['destacado']), fn ($q) => $q->where('destacado', $filtros['destacado']))
            ->latest('id')->paginate(20)->through($this->producto(...));
    }

    public function estadoProducto(Request $request, int $id): array
    {
        $datos = $request->validate(['activo' => 'required|boolean']);
        abort_if((bool) $datos['activo'], 422, 'Esta operación retira el producto del catálogo.');
        $producto = Producto::with('artesano:id,name')->findOrFail($id);
        $producto->update(['activo' => false]);

        return $this->producto($producto);
    }

    public function reportes(Request $request, \App\Services\ReporteAdmin $reportes): array
    {
        return $reportes->resumen($reportes->consulta($request));
    }

    public function exportar(Request $request, \App\Services\ReporteAdmin $reportes): array
    {
        return ['nombre' => 'reporte-artcraft.csv', 'csv' => $reportes->csv($reportes->consulta($request))];
    }

    public function perfil(Request $request): array
    {
        return $this->usuario($request->user());
    }

    public function actualizarPerfil(Request $request): array
    {
        $usuario = $request->user();
        if (is_string($request->input('email'))) {
            $request->merge(['email' => \Illuminate\Support\Str::lower(trim($request->input('email')))]);
        }
        $datos = $request->validate(['name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users')->ignore($usuario->id)],
            'password_actual' => 'required|string|max:255']);
        $this->verificarClave($usuario, $datos['password_actual']);
        try {
            $usuario->update(['name' => $datos['name'], 'email' => $datos['email']]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Este correo ya está registrado.']);
        }

        return $this->usuario($usuario);
    }

    public function cambiarClave(Request $request)
    {
        $datos = $request->validate(['password_actual' => 'required|string|max:255',
            'password' => ['bail','required','string','min:8','max:72','confirmed','different:password_actual',
                static function ($campo, $valor, $error): void {
                    if (strlen($valor) > 72) $error('La contraseña supera el tamaño permitido.');
                }]]);
        DB::transaction(function () use ($request, $datos) {
            $usuario = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $this->verificarClave($usuario, $datos['password_actual']);
            $usuario->forceFill(['password' => $datos['password'], 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
            $usuario->tokens()->delete();
        });

        return response()->noContent();
    }

    private function verificarClave(User $usuario, string $clave): void
    {
        if (! \Illuminate\Support\Facades\Hash::check($clave, $usuario->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['password_actual' => 'La contraseña actual es incorrecta.']);
        }
    }

    private function usuario(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'rol', 'blocked_at', 'created_at']);
    }

    private function producto(Producto $producto): array
    {
        return $producto->only(['id', 'nombre', 'categoria', 'precio', 'stock', 'activo', 'destacado'])
            + ['imagen' => $producto->imagen_url, 'artesano' => $producto->artesano?->only(['id', 'name'])];
    }
}
