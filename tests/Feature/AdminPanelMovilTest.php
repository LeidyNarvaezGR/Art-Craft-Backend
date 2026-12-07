<?php

namespace Tests\Feature;

use App\Models\Orden;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPanelMovilTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/movil/admin/';
    private const CLAVE = 'Clave prueba admin 42';

    public function test_role_filters_and_blocking_protect_admin_accounts_and_revoke_client_sessions(): void
    {
        $admin = $this->cuenta('admin');
        $otro = $this->cuenta('admin');
        $cliente = $this->cuenta('cliente');
        $artesano = $this->cuenta('artesano');
        $tokenCliente = $this->token($cliente);
        $this->getJson(self::URL.'dashboard')->assertUnauthorized();
        $this->getJson(self::URL.'dashboard', $tokenCliente)->assertForbidden();
        $this->getJson(self::URL.'dashboard', $this->token($artesano))->assertForbidden();
        $this->getJson(self::URL.'dashboard', $this->token($admin, true))->assertUnauthorized();

        $token = $this->inicio($admin);
        $this->getJson(self::URL.'usuarios?rol=cliente&q='.urlencode($cliente->email), $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $cliente->id);
        $this->patchJson(self::URL.'usuarios/'.$admin->id.'/estado', ['bloqueado' => true], $token)->assertConflict();
        $this->patchJson(self::URL.'usuarios/'.$otro->id.'/estado', ['bloqueado' => true], $token)->assertNotFound();
        $this->patchJson(self::URL.'usuarios/'.$cliente->id.'/estado', ['bloqueado' => true], $token)->assertOk();
        $this->getJson('/api/movil/auth/sesion', $tokenCliente)->assertUnauthorized();
        $this->postJson('/api/movil/auth/login', ['email' => $cliente->email, 'password' => self::CLAVE])->assertForbidden();
        $this->getJson(self::URL.'usuarios?estado=bloqueado', $token)->assertJsonCount(1, 'data');
        $this->patchJson(self::URL.'usuarios/'.$cliente->id.'/estado', ['bloqueado' => false], $token)->assertOk();
        $this->getJson(self::URL.'usuarios/'.$cliente->id, $token)->assertJsonPath('blocked_at', null);
        $this->assertNull($otro->fresh()->blocked_at);
    }

    public function test_catalog_reports_and_order_details_match_the_web_operations(): void
    {
        $token = $this->inicio($this->cuenta('admin'));
        $artesano = $this->cuenta('artesano');
        $producto = Producto::create(['nombre' => 'Pieza azul', 'descripcion' => 'Hecha a mano',
            'categoria' => 'Madera', 'precio' => 25000, 'stock' => 8, 'imagen' => 'pieza.png',
            'ruta_detalle' => 'mostrar-producto', 'artesano_id' => $artesano->id]);
        $orden = Orden::create(['nombre_cliente' => 'Comprador QA', 'email' => 'comprador@example.test',
            'telefono' => '3001234567', 'direccion' => 'Calle 12', 'ciudad' => 'Popayán',
            'referencia' => 'ART-'.Str::uuid(), 'subtotal' => 25000, 'envio' => 10000, 'total' => 35000,
            'moneda' => 'COP', 'estado' => 'entregado', 'metodo_pago' => '+formula', 'estado_pago' => 'aprobado']);
        $orden->items()->create(['producto_id' => $producto->id, 'artesano_id' => $artesano->id,
            'nombre' => $producto->nombre, 'cantidad' => 1, 'precio' => 25000, 'subtotal' => 25000]);
        DB::table('intentos_pago')->insert(['orden_id' => $orden->id, 'intento' => Str::uuid(),
            'metodo' => 'tarjeta', 'resultado' => 'aprobado', 'total' => 35000, 'created_at' => now()]);

        $this->getJson(self::URL.'dashboard', $token)->assertOk()->assertJsonPath('importe_simulado', 35000)
            ->assertJsonPath('cobros_reales', null)->assertJsonPath('pedidos_entregados', 1);
        $this->getJson(self::URL.'pedidos?q=comprador%40example.test&estado_pago=aprobado', $token)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $orden->id);
        $this->getJson(self::URL.'pedidos?q='.$orden->id, $token)->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'pedidos/'.$orden->id, $token)->assertJsonPath('productos.0.artesano', $artesano->name);
        $this->getJson(self::URL.'reportes?desde=2020-01-01', $token)->assertOk()
            ->assertJsonPath('importe', 35000)->assertJsonPath('productos.0.cantidad', 1);
        $this->getJson(self::URL.'reportes?desde=2020-01-01&hasta=2019-01-01', $token)->assertUnprocessable();
        $csv = $this->getJson(self::URL.'reportes/exportar', $token)->assertOk()->json('csv');
        $this->assertStringContainsString("'+formula", $csv);

        $this->getJson(self::URL.'productos?categoria=Madera&q=Pieza&activo=1', $token)->assertJsonCount(1, 'data');
        $this->patchJson(self::URL.'productos/'.$producto->id.'/estado', ['activo' => false], $token)->assertOk();
        $this->getJson('/api/catalogo')->assertJsonCount(0);
        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'artesano_id' => $artesano->id, 'activo' => false]);
        $this->assertDatabaseHas('orden_items', ['orden_id' => $orden->id, 'producto_id' => $producto->id]);
    }

    public function test_profile_requires_current_password_and_revokes_sessions_after_password_change(): void
    {
        $admin = $this->cuenta('admin');
        $token = $this->inicio($admin);
        $this->getJson(self::URL.'perfil', $token)->assertOk()->assertJsonPath('id', $admin->id);
        $datos = ['name' => 'Admin QA', 'email' => 'nuevo@example.test', 'password_actual' => 'incorrecta'];
        $this->patchJson(self::URL.'perfil', $datos, $token)->assertUnprocessable();
        $datos['password_actual'] = self::CLAVE;
        $this->patchJson(self::URL.'perfil', $datos, $token)->assertOk()->assertJsonPath('email', $datos['email']);
        $this->patchJson(self::URL.'perfil/contrasena', ['password_actual' => self::CLAVE,
            'password' => 'Nueva clave QA 42', 'password_confirmation' => 'Nueva clave QA 42'], $token)->assertNoContent();
        $this->getJson(self::URL.'perfil', $token)->assertUnauthorized();
        $this->assertTrue(Hash::check('Nueva clave QA 42', $admin->fresh()->password));
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Auth::forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function cuenta(string $rol): User
    {
        $usuario = User::factory()->create(['rol' => $rol, 'password' => self::CLAVE]);
        if ($rol === 'admin') $usuario->forceFill(['mobile_admin_enabled_at' => now()])->save();
        return $usuario;
    }

    private function token(User $usuario, bool $vencido = false): array
    {
        return ['Authorization' => 'Bearer '.$usuario->createToken('prueba', ['mobile'],
            $vencido ? now()->subMinute() : now()->addHour())->plainTextToken];
    }

    private function inicio(User $admin): array
    {
        $respuesta = $this->postJson('/api/movil/auth/login', ['email' => $admin->email, 'password' => self::CLAVE])
            ->assertOk()->assertJsonPath('user.role', 'admin');

        return ['Authorization' => 'Bearer '.$respuesta->json('token')];
    }
}
