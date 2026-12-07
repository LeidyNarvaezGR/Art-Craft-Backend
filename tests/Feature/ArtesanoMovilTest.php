<?php

namespace Tests\Feature;

use App\Models\Orden;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArtesanoMovilTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/movil/artesano/';
    private const CLAVE = 'Clave aislada de artesano 42';

    public function test_products_are_owned_and_images_are_validated_and_stored_locally(): void
    {
        Storage::fake('local');
        $artesano = $this->usuario('artesano');
        $otro = $this->usuario('artesano');
        $token = $this->token($artesano);
        $datos = ['nombre' => 'Anillo', 'descripcion' => 'Hecho a mano', 'categoria' => 'Bisutería',
            'precio' => 25000, 'stock' => 4, 'activo' => true, 'artesano_id' => $otro->id];

        $this->postJson(self::BASE.'productos', $datos, $token)->assertUnprocessable()->assertJsonValidationErrors('imagen');
        $this->post(self::BASE.'productos', $datos + ['imagen' => UploadedFile::fake()->create('texto.txt', 1)], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('imagen');
        $this->post(self::BASE.'productos', $datos + ['imagen' => $this->imagen()->size(4097)], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('imagen');

        $creado = $this->post(self::BASE.'productos', $datos + ['imagen' => $this->imagen()], $token)
            ->assertCreated()->assertJsonPath('precio', 25000)->json();
        $id = $creado['id'];
        $this->assertDatabaseHas('productos', ['id' => $id, 'artesano_id' => $artesano->id]);
        Storage::disk('local')->assertExists('imagenes-artesano/'.basename($creado['imagen']));
        $this->get($creado['imagen'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $tokenOtro = $this->token($otro);
        $this->getJson(self::BASE.'productos', $tokenOtro)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::BASE.'productos/'.$id, $datos, $tokenOtro)->assertNotFound();
        $this->deleteJson(self::BASE.'productos/'.$id, [], $tokenOtro)->assertNotFound();

        $modificado = array_replace($datos, ['precio' => 30000, 'stock' => 2]);
        $this->postJson(self::BASE.'productos/'.$id, $modificado, $token)
            ->assertOk()->assertJsonPath('precio', 30000)->assertJsonPath('stock', 2)->assertJsonPath('imagen', $creado['imagen']);
        $this->getJson(self::BASE.'dashboard', $token)->assertOk()->assertJsonPath('activos', 1)
            ->assertJsonPath('pocas_existencias', 1)->assertJsonPath('ingresos', 0);
        $this->deleteJson(self::BASE.'productos/'.$id, [], $token)->assertOk();
        $this->getJson('/api/catalogo')->assertOk()->assertJsonCount(0);
        $this->assertDatabaseHas('productos', ['id' => $id, 'activo' => false]);
        $this->getJson(self::BASE.'dashboard', $token)->assertJsonPath('inactivos', 1);
    }

    public function test_orders_and_income_only_include_the_artisans_own_lines(): void
    {
        $uno = $this->usuario('artesano');
        $otro = $this->usuario('artesano');
        $cliente = $this->usuario('cliente');

        foreach (['aprobado', 'pendiente'] as $estado) {
            $orden = Orden::create([
                'usuario_id' => $cliente->id, 'nombre_cliente' => 'Privado', 'email' => 'privado@example.test',
                'telefono' => '3000000000', 'direccion' => 'Domicilio privado', 'ciudad' => 'Popayán',
                'referencia' => 'ART-'.Str::uuid(), 'subtotal' => 50000, 'envio' => 10000, 'total' => 60000,
                'moneda' => 'COP', 'estado' => 'confirmada', 'metodo_pago' => 'tarjeta', 'estado_pago' => $estado,
            ]);
            $orden->items()->createMany([
                ['artesano_id' => $uno->id, 'nombre' => 'Pieza propia', 'precio' => 10000, 'cantidad' => 2, 'subtotal' => 20000],
                ['artesano_id' => $otro->id, 'nombre' => 'Pieza ajena', 'precio' => 30000, 'cantidad' => 1, 'subtotal' => 30000],
            ]);
        }
        $token = $this->token($uno);
        $this->getJson(self::BASE.'pedidos', $token)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonCount(1, 'data.0.productos')->assertJsonPath('data.0.importe', 20000)
            ->assertJsonMissingPath('data.0.entrega')->assertDontSee('Pieza ajena')->assertDontSee('Domicilio privado');
        $this->getJson(self::BASE.'ventas', $token)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.estado_pago', 'aprobado')->assertJsonPath('data.0.importe', 20000);
        $this->getJson(self::BASE.'dashboard', $token)->assertOk()->assertJsonPath('pedidos', 2)
            ->assertJsonPath('ventas_aprobadas', 1)->assertJsonPath('ingresos', 20000)
            ->assertJsonPath('mas_vendidos.0.unidades', 2);
        $this->patchJson('/api/movil/admin/pedidos/1/estado', ['estado' => 'en_preparacion'], $token)->assertForbidden();
    }

    public function test_artisan_signs_in_edits_profile_and_password_and_blocked_or_expired_sessions_fail(): void
    {
        $artesano = $this->usuario('artesano');
        $this->getJson(self::BASE.'dashboard')->assertUnauthorized();
        $this->getJson(self::BASE.'dashboard', $this->token($this->usuario('cliente')))->assertForbidden();
        $login = $this->postJson('/api/movil/auth/login', ['email' => $artesano->email, 'password' => self::CLAVE])
            ->assertOk()->assertJsonPath('user.role', 'artesano');
        $token = ['Authorization' => 'Bearer '.$login->json('token')];
        $segundo = $this->token($artesano);

        $this->patchJson(self::BASE.'perfil', ['name' => 'María', 'negocio' => 'Taller', 'rol' => 'admin'], $token)
            ->assertOk()->assertJsonPath('name', 'María')->assertJsonPath('negocio', 'Taller');
        $this->assertSame('artesano', $artesano->refresh()->rol);
        $this->patchJson(self::BASE.'perfil/contrasena', ['password_actual' => 'incorrecta', 'password' => 'Clave nueva de prueba 42',
            'password_confirmation' => 'Clave nueva de prueba 42'], $token)->assertUnprocessable();
        $this->patchJson(self::BASE.'perfil/contrasena', ['password_actual' => self::CLAVE, 'password' => 'Clave nueva de prueba 42',
            'password_confirmation' => 'Clave nueva de prueba 42'], $token)->assertNoContent();
        $this->assertTrue(Hash::check('Clave nueva de prueba 42', $artesano->refresh()->password));
        $this->getJson(self::BASE.'perfil', $segundo)->assertUnauthorized();
        $this->getJson(self::BASE.'perfil', $this->token($artesano, true))->assertUnauthorized();
        $artesano->forceFill(['blocked_at' => now()])->save();
        $this->getJson(self::BASE.'perfil', $token)->assertForbidden();
        $this->postJson('/api/movil/auth/salir', [], $token)->assertNoContent();
        $this->getJson(self::BASE.'perfil', $token)->assertUnauthorized();
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Auth::forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function usuario(string $rol): User
    {
        return User::factory()->create(['rol' => $rol, 'password' => self::CLAVE]);
    }

    private function token(User $user, bool $vencido = false): array
    {
        $token = $user->createToken('prueba', ['mobile'], $vencido ? now()->subMinute() : now()->addHour());
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token->plainTextToken];
    }

    private function imagen(): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j2ioAAAAASUVORK5CYII=');
        return UploadedFile::fake()->createWithContent('pieza.png', $png);
    }
}
