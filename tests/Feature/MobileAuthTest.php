<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/movil/auth/';
    private const PASSWORD = 'Una clave local de prueba 42';

    public function test_registration_only_allows_customer_and_artisan_and_hashes_password(): void
    {
        $data = ['name' => 'Cuenta de prueba', 'email' => 'Registro@example.com', 'password' => self::PASSWORD];

        $this->postJson(self::BASE.'registro', $data + ['role' => 'cliente'])->assertUnprocessable();
        $data['password_confirmation'] = self::PASSWORD;
        $this->postJson(self::BASE.'registro', $data + ['role' => 'admin'])->assertUnprocessable();
        $this->postJson(self::BASE.'registro', $data + ['role' => 'artesano', 'rol' => 'admin'])->assertCreated();
        $this->postJson(self::BASE.'registro', $data + ['role' => 'cliente'])->assertUnprocessable()->assertJsonValidationErrors('email');

        $user = User::where('email', 'registro@example.com')->firstOrFail();
        $this->assertSame('artesano', $user->rol);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));

        $data['email'] = 'cliente@example.com';
        $this->postJson(self::BASE.'registro', $data + ['role' => 'cliente'])->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'cliente@example.com', 'rol' => 'cliente']);
    }

    public function test_roles_are_loaded_from_the_server_and_enforced_on_the_artisan_route(): void
    {
        $this->getJson(self::BASE.'sesion')->assertUnauthorized();
        $this->postJson('/api/productos')->assertUnauthorized();

        foreach (['cliente', 'artesano', 'admin'] as $role) {
            $user = User::factory()->create(['rol' => $role, 'password' => self::PASSWORD]);
            if ($role === 'admin') {
                $this->login($user)->assertForbidden();
                $user->forceFill(['mobile_admin_enabled_at' => now()])->save();
            }
            $this->postJson(self::BASE.'login', ['email' => $user->email, 'password' => 'incorrecta'])->assertUnauthorized();
            $token = $this->login($user)->assertOk()->assertJsonPath('user.role', $role)->json('token');
            Auth::forgetGuards();
            $this->getJson(self::BASE.'sesion', $this->bearer($token))->assertOk()->assertJsonPath('user.id', $user->id);
            Auth::forgetGuards();
            $this->postJson('/api/productos', [], $this->bearer($token))->assertStatus($role === 'artesano' ? 422 : 403);
            Auth::forgetGuards();
        }
    }

    public function test_blocked_expired_and_revoked_sessions_are_rejected(): void
    {
        $user = User::factory()->create(['rol' => 'cliente', 'password' => self::PASSWORD]);
        $token = $this->login($user)->assertOk()->json('token');

        $user->forceFill(['blocked_at' => now()])->save();
        $this->login($user)->assertForbidden();
        $this->getJson(self::BASE.'sesion', $this->bearer($token))->assertForbidden();

        Auth::forgetGuards();
        $this->postJson(self::BASE.'salir', [], $this->bearer($token))->assertNoContent();
        Auth::forgetGuards();
        $this->getJson(self::BASE.'sesion', $this->bearer($token))->assertUnauthorized();

        $user->forceFill(['blocked_at' => null])->save();
        $token = $this->login($user)->assertOk()->json('token');
        $this->travel(8)->days();
        Auth::forgetGuards();
        $this->getJson(self::BASE.'sesion', $this->bearer($token))->assertUnauthorized();
    }

    public function test_password_reset_uses_a_single_use_mail_code_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['rol' => 'cliente', 'password' => self::PASSWORD]);
        $token = $this->login($user)->assertOk()->json('token');

        $response = $this->postJson(self::BASE.'recuperar', ['email' => $user->email])->assertOk();
        $this->postJson(self::BASE.'recuperar', ['email' => 'inexistente@example.com'])
            ->assertOk()->assertExactJson($response->json());

        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        preg_match('/[a-f0-9]{64}/', $mail->getTextBody(), $match);
        $this->assertNotEmpty($match);
        $data = [
            'email' => $user->email, 'token' => $match[0],
            'password' => self::PASSWORD.' nueva', 'password_confirmation' => self::PASSWORD.' nueva',
        ];

        $this->postJson(self::BASE.'restablecer', $data)->assertOk();
        $this->postJson(self::BASE.'restablecer', $data)->assertUnprocessable();
        Auth::forgetGuards();
        $this->getJson(self::BASE.'sesion', $this->bearer($token))->assertUnauthorized();
        $this->login($user)->assertUnauthorized();
        $this->postJson(self::BASE.'login', ['email' => $user->email, 'password' => $data['password']])->assertOk();
    }

    private function login(User $user)
    {
        return $this->postJson(self::BASE.'login', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
