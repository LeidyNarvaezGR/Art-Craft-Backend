<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class PedidosMovilTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/movil/';
    private const ENTREGA = ['telefono' => '3001234567', 'direccion' => 'Calle 10 # 23-40', 'ciudad' => 'Popayán'];

    public function test_checkout_uses_server_prices_checks_owner_stock_and_expiration(): void
    {
        $cliente = $this->cuenta();
        $otro = $this->cuenta();
        $producto = $this->producto();
        $this->postJson(self::BASE.'checkout/cotizar', ['productos' => []], $cliente)->assertUnprocessable();
        $this->cotizar($cliente, $producto, 1, ['telefono' => 'x'])->assertUnprocessable();
        $this->cotizar($cliente, $producto, 8)->assertConflict();
        $cotizacion = $this->cotizar($cliente, $producto)->assertCreated()->assertJsonPath('total', 60000)->json('cotizacion_id');

        $datos = $this->datosOrden($cotizacion);
        $this->postJson(self::BASE.'pedidos', $datos, $otro)->assertNotFound();
        $producto->update(['precio' => 30000]);
        $this->postJson(self::BASE.'pedidos', $datos, $cliente)->assertConflict();

        $nueva = $this->cotizar($cliente, $producto)->assertCreated()->json('cotizacion_id');
        $this->travel(16)->minutes();
        $this->postJson(self::BASE.'pedidos', $this->datosOrden($nueva), $cliente)->assertConflict();
        $this->assertDatabaseCount('ordenes', 0);
    }

    public function test_purchases_payments_retries_and_staff_permissions(): void
    {
        $cliente = $this->cuenta();
        $otro = $this->cuenta();
        $artesano = User::factory()->create(['rol' => 'artesano']);
        $vendedor = $this->token($artesano);
        $otroVendedor = $this->cuenta('artesano');
        $admin = $this->cuenta('admin');
        $producto = $this->producto($artesano->id);
        $cotizacion = $this->cotizar($cliente, $producto)->assertCreated()->json('cotizacion_id');
        $datos = $this->datosOrden($cotizacion);
        $orden = $this->postJson(self::BASE.'pedidos', $datos, $cliente)->assertCreated()->assertJsonPath('total', 60000)->json('id');
        $this->postJson(self::BASE.'pedidos', $datos, $cliente)->assertOk()->assertJsonPath('id', $orden);
        $this->postJson(self::BASE.'pedidos', $this->datosOrden($cotizacion), $cliente)->assertConflict();
        $this->assertDatabaseCount('ordenes', 1);

        $ruta = self::BASE."pedidos/{$orden}";
        $this->getJson($ruta, $otro)->assertNotFound();
        $this->getJson(self::BASE.'pedidos', $otro)->assertJsonCount(0, 'data');
        $this->getJson(self::BASE.'pedidos', $cliente)->assertJsonCount(1, 'data');
        $this->postJson($ruta.'/pago', ['intento_pago' => Str::uuid()->toString()], $otro)->assertNotFound();
        $this->postJson($ruta.'/pago', ['intento_pago' => Str::uuid()->toString(), 'resultado' => 'aprobado'], $cliente)->assertUnprocessable();

        foreach (['pendiente', 'rechazado', 'aprobado'] as $estado) {
            config(['pagos.resultado_simulado' => $estado]);
            $pago = ['intento_pago' => Str::uuid()->toString()];
            $this->postJson($ruta.'/pago', $pago, $cliente)->assertOk()->assertJsonPath('estado_pago', $estado);
            $this->postJson($ruta.'/pago', $pago, $cliente)->assertOk()->assertJsonPath('estado_pago', $estado);
        }
        $this->postJson($ruta.'/pago', ['intento_pago' => Str::uuid()->toString()], $cliente)->assertOk();
        $this->assertDatabaseCount('intentos_pago', 3);
        $this->assertSame(3, (int) $producto->refresh()->stock);
        $this->getJson($ruta, $cliente)->assertJsonPath('estado_pedido', 'confirmada');
        $this->getJson(self::BASE.'artesano/ventas', $vendedor)->assertJsonPath('data.0.importe', 50000);
        $this->getJson(self::BASE.'artesano/ventas', $otroVendedor)->assertJsonCount(0, 'data');
        $this->getJson(self::BASE.'admin/pedidos', $cliente)->assertForbidden();
        $this->getJson(self::BASE.'admin/pedidos', $admin)->assertJsonCount(1, 'data');
        $administrar = self::BASE."admin/pedidos/{$orden}/estado";
        $this->patchJson($administrar, ['estado' => 'en_preparacion'], $cliente)->assertForbidden();
        $this->patchJson($administrar, ['estado' => 'entregado'], $admin)->assertConflict();
        foreach (['en_preparacion', 'enviado', 'entregado'] as $estado) {
            $this->patchJson($administrar, ['estado' => $estado], $admin)->assertOk()
                ->assertJsonPath('estado_pedido', $estado)->assertJsonPath('estado_pago', 'aprobado');
        }

        $this->travel(2)->hours();
        $this->getJson($ruta, $cliente)->assertUnauthorized();
    }

    public function test_payment_cannot_approve_if_stock_changed_after_order_creation(): void
    {
        $cliente = $this->cuenta();
        $producto = $this->producto();
        $cotizacion = $this->cotizar($cliente, $producto)->assertCreated()->json('cotizacion_id');
        $id = $this->postJson(self::BASE.'pedidos', $this->datosOrden($cotizacion), $cliente)->assertCreated()->json('id');
        $producto->update(['stock' => 1]);
        $this->postJson(self::BASE."pedidos/{$id}/pago", ['intento_pago' => Str::uuid()->toString()], $cliente)->assertConflict();
        $this->assertDatabaseCount('intentos_pago', 0);
        $this->assertDatabaseHas('ordenes', ['id' => $id, 'estado_pago' => 'pendiente']);
    }

    public function test_web_checkout_contract_can_still_create_and_confirm(): void
    {
        $producto = $this->producto();
        config(['services.artcraft_demo.key' => 'solo-prueba-aislada']);
        $datos = self::ENTREGA + [
            'nombre' => 'Cliente web', 'email' => 'example@example.com',
            'metodo_pago' => 'tarjeta', 'intento_compra' => Str::uuid()->toString(),
            'productos' => [['id' => $producto->id, 'cantidad' => 2]],
        ];
        $orden = $this->postJson('/api/pago/crear', $datos)->assertCreated()->assertJsonPath('total', 60000)->json();
        $confirmar = ['orden_id' => $orden['orden_id'], 'referencia' => $orden['referencia']];
        $this->postJson('/api/pago/confirmar-simulado', $confirmar)->assertForbidden();
        foreach ([0, 1] as $reintento) {
            $this->postJson('/api/pago/confirmar-simulado', $confirmar, ['X-Artcraft-Demo-Key' => 'solo-prueba-aislada'])
                ->assertOk()->assertJsonPath('estado_pago', 'aprobado');
        }
        $this->assertDatabaseHas('ordenes', ['id' => $orden['orden_id'], 'usuario_id' => null]);
        $this->assertDatabaseCount('intentos_pago', 1);
        $this->assertSame(3, (int) $producto->refresh()->stock);
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Auth::forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function cuenta(string $rol = 'cliente'): array
    {
        $user = User::factory()->create(['rol' => $rol]);
        if ($rol === 'admin') {
            $user->forceFill(['mobile_admin_enabled_at' => now()])->save();
        }

        return $this->token($user);
    }

    private function token(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('prueba', ['mobile'], now()->addHour())->plainTextToken];
    }

    private function producto(?int $artesano = null): Producto
    {
        return Producto::create([
            'nombre' => 'Canasto', 'precio' => 25000, 'categoria' => 'Madera', 'descripcion' => 'Hecho a mano',
            'imagen' => 'canasto.png', 'ruta_detalle' => 'mostrar-producto', 'stock' => 5, 'artesano_id' => $artesano,
        ]);
    }

    private function cotizar(array $headers, Producto $producto, int $cantidad = 2, array $entrega = self::ENTREGA)
    {
        return $this->postJson(self::BASE.'checkout/cotizar', [
            'productos' => [['id' => $producto->id, 'cantidad' => $cantidad, 'precio' => 1]],
            'entrega' => $entrega,
        ], $headers);
    }

    private function datosOrden(string $id): array
    {
        return ['cotizacion_id' => $id, 'metodo_pago' => 'tarjeta', 'intento_compra' => Str::uuid()->toString(), 'total' => 1];
    }
}
