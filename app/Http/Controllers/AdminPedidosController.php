<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use Illuminate\Http\Request;

class AdminPedidosController extends Controller
{
    public function index(Request $request)
    {
        $clave = config('services.admin_api.token');

        abort_unless(
            is_string($clave) &&
            $clave !== '' &&
            hash_equals(
                $clave,
                (string) $request->bearerToken()
            ),
            403,
            'No autorizado.'
        );

        $ordenes = Orden::with('items')
            ->orderByDesc('id')
            ->get();

        return response()->json($ordenes);
    }
}
