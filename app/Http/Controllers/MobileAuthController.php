<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MobileAuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $this->validateEmail($request, [
            'name' => 'required|string|max:120',
            'role' => 'required|in:cliente,artesano',
            'password' => $this->passwordRules(),
        ]);

        try {
            User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'rol' => $data['role'], 'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Este correo ya está registrado.']);
        }

        return response()->json(['message' => 'Cuenta creada.'], 201);
    }

    public function login(Request $request)
    {
        $data = $this->validateEmail($request, ['password' => 'required|string|max:255']);

        return DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            abort_unless($user && Hash::check($data['password'], $user->password), 401, 'Correo o contraseña incorrectos.');
            abort_if(! $user->canAccessMobile(), 403, 'Cuenta sin acceso móvil.');

            $expires = now()->addDays(7);
            $token = $user->createToken('Art Craft móvil', ['mobile'], $expires);

            return response()->json([
                'token' => $token->plainTextToken,
                'expires_at' => $expires->toISOString(),
                'user' => $this->profile($user),
            ])->header('Cache-Control', 'no-store');
        });
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->profile($request->user())])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function forgot(Request $request)
    {
        $data = $this->validateEmail($request);
        $mailer = config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");
        abort_if(! app()->environment('testing') && ! in_array($transport, ['smtp', 'ses', 'postmark', 'resend', 'mailgun', 'sendmail'], true), 503, 'Correo de recuperación no disponible.');

        Password::sendResetLink($data, static function (User $user, string $code): void {
            if (! $user->canAccessMobile()) {
                return;
            }

            Mail::raw(
                "Código para recuperar tu contraseña en Art Craft móvil:\n\n{$code}\n\nSi no lo solicitaste, ignora este mensaje.",
                static fn ($message) => $message->to($user->email)->subject('Recuperación de contraseña')
            );
        });

        return response()->json(['message' => 'Si existe la cuenta, recibirás un código de recuperación.']);
    }

    public function reset(Request $request)
    {
        $data = $this->validateEmail($request, [
            'token' => 'required|string|max:128',
            'password' => $this->passwordRules(),
        ]);

        $status = DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (! $user?->canAccessMobile()) {
                return Password::INVALID_TOKEN;
            }

            return Password::reset($data, static function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'El código es inválido o venció.']);
        }

        return response()->json(['message' => 'Contraseña actualizada.']);
    }

    private function validateEmail(Request $request, array $rules = []): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        return $request->validate(['email' => 'required|email|max:254', ...$rules]);
    }

    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed', static function ($attribute, $value, $fail) {
            if (strlen($value) > 72) {
                $fail('La contraseña supera el tamaño permitido.');
            }
        }];
    }

    private function profile(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->rol];
    }
}
