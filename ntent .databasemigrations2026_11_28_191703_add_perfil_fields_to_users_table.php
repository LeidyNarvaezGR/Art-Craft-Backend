[1mdiff --git a/app/Http/Controllers/ContenidoController.php b/app/Http/Controllers/ContenidoController.php[m
[1mindex 081f4ac..ed194c9 100644[m
[1m--- a/app/Http/Controllers/ContenidoController.php[m
[1m+++ b/app/Http/Controllers/ContenidoController.php[m
[36m@@ -6,6 +6,7 @@[m
 use Illuminate\Contracts\View\View;[m
 use Illuminate\Http\RedirectResponse;[m
 use Illuminate\Http\Request;[m
[32m+[m[32muse App\Services\CloudinaryService;[m
 [m
 class ContenidoController extends Controller[m
 {[m
[36m@@ -41,4 +42,14 @@[m [mpublic function enviarMensaje(Request $request): RedirectResponse[m
 [m
         return back()->with('mensaje', 'Mensaje enviado (demo). Gracias por escribirnos.');[m
     }[m
[32m+[m[32m    public function imagenes(CloudinaryService $cloudinary)[m
[32m+[m[32m{[m
[32m+[m[32m    $imagenes = [];[m
[32m+[m
[32m+[m[32m    foreach (config('imagenes', []) as $nombre => $publicId) {[m
[32m+[m[32m        $imagenes[$nombre] = $cloudinary->obtenerUrl($publicId);[m
[32m+[m[32m    }[m
[32m+[m
[32m+[m[32m    return response()->json($imagenes);[m
[32m+[m[32m}[m
 }[m
[1mdiff --git a/routes/api.php b/routes/api.php[m
[1mindex ee459a8..2c5a5b3 100644[m
[1m--- a/routes/api.php[m
[1m+++ b/routes/api.php[m
[36m@@ -5,6 +5,7 @@[m
 use App\Http\Controllers\ArtesanoController;[m
 use Illuminate\Support\Facades\Route;[m
 use Illuminate\Http\Request;[m
[32m+[m[32muse App\Http\Controllers\ContenidoController;[m
 [m
 /*[m
 |--------------------------------------------------------------------------[m
[36m@@ -98,4 +99,5 @@[m
         'mensaje' => 'Producto registrado correctamente',[m
         'producto' => $producto,[m
     ], 201);[m
[31m-});[m
\ No newline at end of file[m
[32m+[m[32m});[m
[41m+[m
