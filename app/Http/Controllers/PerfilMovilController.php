<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FotoPerfilMovil;
use App\Services\PagoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PerfilMovilController extends Controller
{
    public function __construct(private FotoPerfilMovil $fotos) {}

    public function show(Request $request)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        return response()->json($this->perfil($request->user()))->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        $usuario = $request->user();
        if ($usuario->rol === 'cliente' && is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $reglas = ['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u']];
        $reglas += $usuario->rol === 'cliente'
            ? ['email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($usuario)],
                'password_actual' => 'nullable|string|max:255']
            : ['negocio' => 'nullable|string|max:120'];
        $datos = $request->validate($reglas);

        try {
            $actual = DB::transaction(function () use ($usuario, $datos) {
                $actual = User::whereKey($usuario->id)->lockForUpdate()->firstOrFail();
                $actual->name = $datos['name'];
                if ($actual->rol === 'cliente' && $datos['email'] !== $actual->email) {
                    $this->verificarClave($actual, $datos['password_actual'] ?? '');
                    $actual->email = $datos['email'];
                    $actual->email_verified_at = null;
                }
                if ($actual->rol === 'artesano' && array_key_exists('negocio', $datos)) {
                    $actual->negocio = $datos['negocio'];
                }
                $actual->save();
                return $actual;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ese correo electrónico ya está registrado.']);
        }

        return $this->perfil($actual);
    }

    public function clave(Request $request)
    {
        abort_unless($request->user()->rol === 'cliente', 403);
        $datos = $request->validate([
            'password_actual' => 'required|string|max:255',
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', 'different:password_actual',
                function ($campo, $valor, $fallar) {
                    if (strlen($valor) > 72 || str_contains($valor, "\0")) $fallar('La contraseña debe tener hasta 72 bytes y no contener caracteres nulos.');
                }],
        ]);

        DB::transaction(function () use ($request, $datos) {
            $usuario = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $this->verificarClave($usuario, $datos['password_actual']);
            $usuario->forceFill(['password' => $datos['password'], 'remember_token' => null])->save();
            $usuario->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();
        });

        return response()->noContent();
    }

    public function subirFoto(Request $request)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        $datos = $request->validate(['foto' => ['required', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp',
            'max:2048', 'dimensions:max_width=4096,max_height=4096']], [
            'foto.mimetypes' => 'Elige una imagen JPG, PNG o WebP.',
            'foto.max' => 'La foto no puede pesar más de 2 MB.',
            'foto.dimensions' => 'La foto no puede superar 4096 × 4096 píxeles.',
        ]);

        return $this->cambiarFoto($request, $this->fotos->subir($datos['foto']));
    }

    public function quitarFoto(Request $request)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        return $this->cambiarFoto($request, ['foto_perfil' => null, 'foto_formato' => null]);
    }

    public function archivo(int $usuario, string $archivo)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $ruta = 'fotos-perfil/'.$archivo;
        abort_unless(User::whereKey($usuario)->where('foto_perfil', $ruta)->exists(), 404);
        $disco = Storage::disk('local');
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function notificaciones(Request $request)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        $usuario = $request->user();
        $avisos = $usuario->notifications()->latest('created_at')->orderBy('id')->paginate(20)->through(fn ($n) => [
            'id' => $n->id, 'tipo' => $n->type, 'fecha' => $n->created_at, 'leida' => $n->read_at !== null,
            ...$n->data,
        ]);

        return $avisos->toArray() + ['pendientes' => $usuario->unreadNotifications()->count()];
    }

    public function leer(Request $request, ?string $id = null)
    {
        abort_unless(in_array($request->user()->rol, ['cliente', 'artesano'], true), 403);
        if ($id === null) {
            $request->user()->unreadNotifications()->update(['read_at' => now()]);
        } else {
            $request->user()->notifications()->findOrFail($id)->markAsRead();
        }
        return response()->noContent();
    }

    public function metodos()
    {
        return ['metodos' => PagoService::METODOS, 'simulado' => true,
            'disponible' => app()->environment('local', 'testing')];
    }

    private function perfil(User $usuario): array
    {
        return $usuario->only(['id', 'name', 'email', 'negocio']) + [
            'foto' => $this->fotos->url($usuario),
            'notificaciones_pendientes' => $usuario->unreadNotifications()->count(),
        ];
    }

    private function cambiarFoto(Request $request, array $foto): array
    {
        try {
            [$usuario, $anterior, $formato] = DB::transaction(function () use ($request, $foto) {
                $usuario = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $anterior = $usuario->foto_perfil;
                $formato = $usuario->foto_formato;
                $usuario->forceFill($foto)->save();
                return [$usuario, $anterior, $formato];
            });
        } catch (\Throwable $error) {
            $this->fotos->limpiar($foto['foto_perfil'], $foto['foto_formato']);
            throw $error;
        }

        $this->fotos->limpiar($anterior, $formato);
        return $this->perfil($usuario);
    }

    private function verificarClave(User $usuario, string $clave): void
    {
        if ($clave === '' || strlen($clave) > 72 || str_contains($clave, "\0") || ! Hash::check($clave, $usuario->password)) {
            throw ValidationException::withMessages(['password_actual' => 'Confirma con tu contraseña actual.']);
        }
    }
}
