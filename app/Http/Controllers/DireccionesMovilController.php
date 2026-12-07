<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DireccionesMovilController extends Controller
{
    public static function reglas(string $prefijo = ''): array
    {
        return [
            $prefijo.'telefono' => ['required', 'string', 'regex:/^\+?[0-9 ()-]{7,25}$/', 'regex:/(?:\d\D*){7}/'],
            $prefijo.'direccion' => 'required|string|min:5|max:200',
            $prefijo.'ciudad' => 'required|string|min:2|max:100',
        ];
    }

    public function index(Request $request)
    {
        return $this->propias($request)->orderByDesc('id')->paginate(15);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $id = DB::table('direcciones_moviles')->insertGetId($datos + [
            'usuario_id' => $request->user()->id, 'updated_at' => now(), 'created_at' => now(),
        ]);

        return response()->json($this->propias($request)->find($id), 201);
    }

    public function update(Request $request, int $id)
    {
        $consulta = $this->propias($request)->where('id', $id);
        abort_unless($consulta->exists(), 404);
        $consulta->update($this->validar($request) + ['updated_at' => now()]);

        return $consulta->first() ?? abort(404);
    }

    public function destroy(Request $request, int $id)
    {
        abort_unless($this->propias($request)->where('id', $id)->delete(), 404);

        return response()->noContent();
    }

    private function propias(Request $request)
    {
        return DB::table('direcciones_moviles')->where('usuario_id', $request->user()->id);
    }

    private function validar(Request $request): array
    {
        return $request->validate(['etiqueta' => 'required|string|max:60'] + self::reglas());
    }
}
