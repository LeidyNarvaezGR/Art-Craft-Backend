<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PerfilMovilTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/movil/';
    private const CLAVE = 'Clave aislada de perfil 75';

    public function test_profiles_update_only_the_authenticated_user_and_email_requires_password(): void
    {
        [$cliente, $token] = $this->cuenta('cliente');
        [$artesano, $otro] = $this->cuenta('artesano');
        [, $admin] = $this->cuenta('admin');

        $this->getJson(self::API.'perfil')->assertUnauthorized();
        $this->getJson(self::API.'perfil', $admin)->assertForbidden();
        $this->patchJson(self::API.'perfil', ['name' => 'Nuevo Cliente', 'email' => 'nuevo@example.test'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password_actual');
        $this->patchJson(self::API.'perfil', [
            'id' => $artesano->id, 'rol' => 'admin', 'name' => 'Nuevo Cliente',
            'email' => 'nuevo@example.test', 'password_actual' => self::CLAVE,
        ], $token)->assertOk()->assertJsonPath('id', $cliente->id)->assertJsonPath('email', 'nuevo@example.test');
        $this->assertSame('cliente', $cliente->fresh()->rol);
        $this->getJson(self::API.'auth/sesion', $token)->assertJsonPath('user.name', 'Nuevo Cliente');
        $this->patchJson(self::API.'perfil', ['name' => 'Nueva Artesana', 'negocio' => 'Taller QA', 'email' => 'ajeno@example.test'], $otro)
            ->assertOk()->assertJsonPath('negocio', 'Taller QA')->assertJsonPath('email', $artesano->email);
        $this->patchJson(self::API.'perfil/contrasena', [
            'password_actual' => self::CLAVE, 'password' => 'Nueva clave 42', 'password_confirmation' => 'Nueva clave 42',
        ], $token)->assertNoContent();
        $this->postJson(self::API.'auth/login', ['email' => 'nuevo@example.test', 'password' => 'Nueva clave 42'])->assertOk();
    }

    public function test_private_photo_can_be_saved_replaced_and_removed_by_each_role(): void
    {
        Storage::fake('local');
        [$cliente, $propio] = $this->cuenta('cliente');
        [$artesano, $otro] = $this->cuenta('artesano');
        $this->post(self::API.'perfil/foto', ['foto' => UploadedFile::fake()->create('archivo.txt', 1)], $propio)
            ->assertUnprocessable()->assertJsonValidationErrors('foto');
        $this->post(self::API.'perfil/foto', ['foto' => $this->foto()->size(2049)], $propio)->assertUnprocessable();
        $url = $this->post(self::API.'perfil/foto', ['foto' => $this->foto()], $propio)->assertOk()->json('foto');
        $archivo = $cliente->fresh()->foto_perfil;
        Storage::disk('local')->assertExists($archivo);
        $this->get(explode('?', $url)[0])->assertForbidden();
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson(self::API.'perfil', $otro)->assertJsonPath('foto', null);
        $this->post(self::API.'perfil/foto', ['foto' => $this->foto()], $otro)->assertOk();
        $this->assertNotNull($artesano->fresh()->foto_perfil);
        $this->post(self::API.'perfil/foto', ['foto' => $this->foto()], $propio)->assertOk();
        Storage::disk('local')->assertMissing($archivo);
        $this->get($url)->assertNotFound();
        $this->deleteJson(self::API.'perfil/foto', [], $propio)->assertOk()->assertJsonPath('foto', null);
        $this->assertNotNull($artesano->fresh()->foto_perfil);
    }

    public function test_address_ownership_and_order_snapshot_and_real_notifications(): void
    {
        [$cliente, $propio] = $this->cuenta('cliente');
        [, $ajeno] = $this->cuenta('cliente');
        [$artesano, $ventas] = $this->cuenta('artesano');

        $entrega = ['telefono' => '3001234567', 'direccion' => 'Calle 12 # 3-45', 'ciudad' => 'Popayán'];
        $datos = ['etiqueta' => 'Casa'] + $entrega;
        $this->postJson(self::API.'direcciones', ['etiqueta' => 'Casa'], $propio)->assertUnprocessable();
        $this->postJson(self::API.'direcciones', $datos, $ventas)->assertForbidden();
        $id = $this->postJson(self::API.'direcciones', $datos, $propio)->assertCreated()->json('id');
        $this->getJson(self::API.'direcciones', $ajeno)->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'direcciones/'.$id, $datos, $ajeno)->assertNotFound();
        $this->deleteJson(self::API.'direcciones/'.$id, [], $ajeno)->assertNotFound();

        $producto = Producto::create(['nombre' => 'Vasija', 'categoria' => 'Cerámica', 'descripcion' => 'Pieza única',
            'precio' => 20000, 'imagen' => 'vasija.png', 'ruta_detalle' => 'mostrar-producto', 'artesano_id' => $artesano->id]);
        $cotizacion = $this->postJson(self::API.'checkout/cotizar', [
            'productos' => [['id' => $producto->id, 'cantidad' => 1]], 'entrega' => $entrega,
        ], $propio)->assertCreated()->json('cotizacion_id');
        $orden = $this->postJson(self::API.'pedidos', [
            'cotizacion_id' => $cotizacion, 'metodo_pago' => 'nequi', 'intento_compra' => Str::uuid()->toString(),
        ], $propio)->assertCreated()->json('id');
        $this->patchJson(self::API.'direcciones/'.$id, array_replace($datos, ['direccion' => 'Carrera 40 # 25']), $propio)->assertOk();
        $this->deleteJson(self::API.'direcciones/'.$id, [], $propio)->assertNoContent();
        $this->getJson(self::API.'pedidos/'.$orden, $propio)->assertJsonPath('entrega.direccion', $entrega['direccion']);

        $pago = ['intento_pago' => Str::uuid()->toString()];
        $this->postJson(self::API.'pedidos/'.$orden.'/pago', $pago, $propio)->assertOk()->assertJsonPath('estado_pago', 'aprobado');
        $this->postJson(self::API.'pedidos/'.$orden.'/pago', $pago, $propio)->assertOk();
        [, $admin] = $this->cuenta('admin');
        $this->patchJson(self::API.'admin/pedidos/'.$orden.'/estado', ['estado' => 'en_preparacion'], $admin)->assertOk();
        $avisos = $this->getJson(self::API.'notificaciones', $propio)->assertJsonPath('pendientes', 3)->json('data');
        $this->assertSame(['entrega', 'pago', 'pedido'], collect($avisos)->pluck('tipo')->sort()->values()->all());
        $this->getJson(self::API.'notificaciones', $ventas)->assertJsonPath('pendientes', 3)->assertJsonPath('data.0.pedido_id', null);
        $this->patchJson(self::API.'notificaciones/'.$avisos[0]['id'].'/leida', [], $ajeno)->assertNotFound();
        $this->patchJson(self::API.'notificaciones/'.$avisos[0]['id'].'/leida', [], $propio)->assertNoContent();
        $this->getJson(self::API.'perfil', $propio)->assertJsonPath('notificaciones_pendientes', 2);
        $this->patchJson(self::API.'notificaciones/leidas', [], $propio)->assertNoContent();
        $this->getJson(self::API.'perfil', $propio)->assertJsonPath('notificaciones_pendientes', 0);
        $this->getJson(self::API.'perfil', $ventas)->assertJsonPath('notificaciones_pendientes', 3);
        $this->getJson(self::API.'metodos-pago', $propio)->assertJsonPath('simulado', true)->assertJsonCount(3, 'metodos');
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Auth::forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function cuenta(string $rol): array
    {
        $user = User::factory()->create(['rol' => $rol, 'password' => self::CLAVE]);
        if ($rol === 'admin') $user->forceFill(['mobile_admin_enabled_at' => now()])->save();
        return [$user, ['Accept' => 'application/json',
            'Authorization' => 'Bearer '.$user->createToken('prueba', ['mobile'], now()->addHour())->plainTextToken]];
    }

    private function foto(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('perfil.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j2ioAAAAASUVORK5CYII='));
    }
}
