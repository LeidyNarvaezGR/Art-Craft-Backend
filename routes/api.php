
<?php

use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\ArtesanoController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPedidosController;
use App\Http\Controllers\ChatbotController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\RecuperacionClaveController;


/*
|--------------------------------------------------------------------------
| API Routes - Art Craft Backend
|--------------------------------------------------------------------------
*/

// --- CATÁLOGO DE PRODUCTOS ---

Route::get('/catalogo', [CatalogoController::class, 'apiCatalogo'])
    ->name('api.catalogo');

Route::get('/catalogo/bisuteria', [CatalogoController::class, 'bisuteria']);

Route::get('/catalogo/ceramica', [CatalogoController::class, 'ceramica']);

Route::get('/catalogo/mascaras', [CatalogoController::class, 'mascaras']);

Route::get('/catalogo/buscar', [CatalogoController::class, 'busqueda']);

Route::get('/producto/{producto}', [CatalogoController::class, 'mostrarProducto']);

Route::get('/catalogo/destacados', [CatalogoController::class, 'masVendidos']);


// --- CARRITO ---

Route::get('/carrito', [App\Http\Controllers\CarritoController::class, 'index'])
    ->name('api.carrito');

Route::post('/carrito/agregar', [App\Http\Controllers\CarritoController::class, 'agregar'])
    ->name('api.carrito.agregar');

Route::post('/carrito/actualizar', [App\Http\Controllers\CarritoController::class, 'actualizar'])
    ->name('api.carrito.actualizar');

Route::post('/carrito/quitar', [App\Http\Controllers\CarritoController::class, 'quitar'])
    ->name('api.carrito.quitar');

Route::post('/carrito/vaciar', [App\Http\Controllers\CarritoController::class, 'vaciar'])
    ->name('api.carrito.vaciar');


// --- PAGOS Y ÓRDENES ---

Route::post('/pago/crear', [PagoController::class, 'crear'])
    ->name('api.pago.crear');

Route::get('/pago/consultar/{orden}', [PagoController::class, 'consultar'])
    ->name('api.pago.consultar');

Route::get('/mis-ordenes', [PagoController::class, 'misOrdenes'])
    ->name('api.mis.ordenes');



// --- PRODUCTOS DEL ARTESANO ---

Route::post('/productos', [ArtesanoController::class, 'guardarProducto'])
    ->name('api.productos.guardar');


// --- CHATBOT ---

Route::post('/chatbot/mensaje', [
    ChatbotController::class,
    'mensaje'
])->middleware('throttle:20,1');


// --- REGISTRO REMOTO DE PRODUCTOS DEL ARTESANO ---

Route::post('/productos/remoto', function (Request $request) {

    $token = $request->bearerToken();

    $tokenEsperado = config('services.artcraft.api_token');

    if (
        !is_string($token) ||
        !is_string($tokenEsperado) ||
        $tokenEsperado === '' ||
        !hash_equals($tokenEsperado, $token)
    ) {
        return response()->json([
            'mensaje' => 'No autorizado'
        ], 401);
    }

    $datos = $request->validate([
        'user_id' => ['required', 'integer', 'min:1'],
        'nombre' => ['required', 'string', 'max:120'],
        'categoria' => ['required', 'string', 'max:60'],
        'precio' => ['required', 'integer', 'min:1'],
        'descripcion' => ['required', 'string', 'max:1000'],
        'imagen' => ['required', 'string', 'max:255'],
        'cloudinary_public_id' => ['required', 'string', 'max:255'],
        'cloudinary_imagen_url' => ['required', 'url', 'max:255'],
    ]);

    $producto = \App\Models\Producto::create([
        ...$datos,
        'ruta_detalle' => 'mostrar-producto',
        'destacado' => false,
    ]);

    return response()->json([
        'mensaje' => 'Producto registrado correctamente',
        'producto' => $producto,
    ], 201);

});


Route::get('/artesanos/{userId}/productos', function (
    Request $request,
    int $userId
) {
    $token = $request->bearerToken();
    $tokenEsperado = config('services.artcraft.api_token');

    if (
        !is_string($token) ||
        !is_string($tokenEsperado) ||
        $tokenEsperado === '' ||
        !hash_equals($tokenEsperado, $token)
    ) {
        return response()->json([
            'mensaje' => 'No autorizado',
        ], 401);
    }

    $productos = \App\Models\Producto::query()
        ->where('user_id', $userId)
        ->latest('id')
        ->get();

    return response()->json($productos);
});


// --- ADMINISTRACIÓN DE PRODUCTOS ---

Route::delete('/admin/productos/{producto}', [
    AdminController::class,
    'eliminarApi'
])->middleware('throttle:30,1');


// --- ADMINISTRACIÓN DE PEDIDOS ---

Route::get('/admin/pedidos', [
    AdminPedidosController::class,
    'index'
]);

// Recuperacion de contraseña: cliente, artesano y administrador

Route::prefix('auth')->group(function () {

    Route::post('/recuperar-clave', [
        RecuperacionClaveController::class,
        'enviarEnlace'
    ])->middleware('throttle:5,1');

    Route::post('/restablecer-clave', [
        RecuperacionClaveController::class,
        'restablecer'
    ])->middleware('throttle:5,1');

});

