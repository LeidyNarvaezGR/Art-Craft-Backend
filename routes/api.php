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


// --- PAGOS SIMULADOS ---

if (app()->environment('local', 'testing')) {

    Route::post(
        '/pago/confirmar-simulado',
        [PagoController::class, 'confirmarSimulado']
    );

}


// --- PRODUCTOS DEL ARTESANO ---

Route::post('/productos', [ArtesanoController::class, 'guardarProducto'])
    ->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class.':artesano'])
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
        'user_id' => ['sometimes', 'required', 'integer', 'min:1'],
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

Route::prefix('movil/auth')->controller(\App\Http\Controllers\MobileAuthController::class)->group(function () {
    Route::post('registro', 'register')->middleware('throttle:5,1,registro-movil');
    Route::post('login', 'login')->middleware('throttle:10,1,login-movil');
    Route::post('recuperar', 'forgot')->middleware('throttle:5,1,recuperar-movil');
    Route::post('restablecer', 'reset')->middleware('throttle:5,1,restablecer-movil');

    Route::get('sesion', 'me')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class]);
    Route::post('salir', 'logout')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class.':logout']);
});

Route::prefix('movil')->middleware('auth:sanctum')->controller(\App\Http\Controllers\PedidosMovilController::class)->group(function () {
    Route::middleware(\App\Http\Middleware\EnsureMobileAccount::class.':cliente')->group(function () {
        Route::post('checkout/cotizar', 'cotizar')->middleware('throttle:20,1');
        Route::post('pedidos', 'crear')->middleware('throttle:20,1');
        Route::post('pedidos/{id}/pago', 'pago')->whereNumber('id')->middleware('throttle:20,1');
        Route::get('pedidos', 'index');
        Route::get('pedidos/{id}', 'show')->whereNumber('id');
    });
    Route::get('artesano/ventas', 'ventas')->middleware(\App\Http\Middleware\EnsureMobileAccount::class.':artesano');
    Route::middleware(\App\Http\Middleware\EnsureMobileAccount::class.':admin')->group(function () {
        Route::get('admin/pedidos', 'adminIndex');
        Route::get('admin/pedidos/{id}', 'adminShow')->whereNumber('id');
        Route::patch('admin/pedidos/{id}/estado', 'adminEstado')->whereNumber('id');
    });
});

Route::get('movil/imagenes-artesano/{archivo}', [\App\Services\ImagenArtesano::class, 'mostrar'])
    ->where('archivo', '[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp)')->name('api.imagen-artesano');

Route::prefix('movil/artesano')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class.':artesano'])
    ->controller(\App\Http\Controllers\ArtesanoMovilController::class)->group(function () {
        Route::get('dashboard', 'dashboard');
        Route::get('productos', 'index');
        Route::get('categorias', 'categorias');
        Route::post('productos', 'crear')->middleware('throttle:10,1');
        Route::post('productos/{id}', 'editar')->whereNumber('id')->middleware('throttle:10,1');
        Route::delete('productos/{id}', 'desactivar')->whereNumber('id');
        Route::get('pedidos', 'pedidos');
        Route::get('perfil', 'perfil');
        Route::patch('perfil', 'actualizarPerfil');
        Route::patch('perfil/contrasena', 'cambiarClave')->middleware('throttle:5,1');
    });

Route::prefix('movil/admin')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class.':admin'])
    ->controller(\App\Http\Controllers\AdminMovilController::class)->group(function () {
        Route::get('dashboard', 'dashboard');
        Route::get('usuarios', 'usuarios');
        Route::get('usuarios/{id}', 'detalleUsuario')->whereNumber('id');
        Route::patch('usuarios/{id}/estado', 'estadoUsuario')->whereNumber('id')->middleware('throttle:20,1');
        Route::get('productos', 'productos');
        Route::patch('productos/{id}/estado', 'estadoProducto')->whereNumber('id');
        Route::get('reportes', 'reportes');
        Route::get('reportes/exportar', 'exportar')->middleware('throttle:5,1');
        Route::get('perfil', 'perfil');
        Route::patch('perfil', 'actualizarPerfil')->middleware('throttle:8,1');
        Route::patch('perfil/contrasena', 'cambiarClave')->middleware('throttle:5,1');
    });

Route::get('movil/perfil/imagen/{usuario}/{archivo}', [\App\Http\Controllers\PerfilMovilController::class, 'archivo'])
    ->whereNumber('usuario')->where('archivo', '[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)')
    ->middleware('signed')->name('movil.foto-privada');

Route::prefix('movil')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class])
    ->controller(\App\Http\Controllers\PerfilMovilController::class)->group(function () {
        Route::get('perfil', 'show');
        Route::patch('perfil', 'update')->middleware('throttle:8,1');
        Route::patch('perfil/contrasena', 'clave')->middleware('throttle:5,1');
        Route::post('perfil/foto', 'subirFoto')->middleware('throttle:10,1');
        Route::delete('perfil/foto', 'quitarFoto');
        Route::get('notificaciones', 'notificaciones');
        Route::patch('notificaciones/leidas', 'leer');
        Route::patch('notificaciones/{id}/leida', 'leer')->whereUuid('id');
        Route::get('metodos-pago', 'metodos')->middleware(\App\Http\Middleware\EnsureMobileAccount::class.':cliente');
    });

Route::prefix('movil/direcciones')->middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileAccount::class.':cliente'])
    ->controller(\App\Http\Controllers\DireccionesMovilController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:12,1');
        Route::patch('{id}', 'update')->whereNumber('id');
        Route::delete('{id}', 'destroy')->whereNumber('id');
    });
