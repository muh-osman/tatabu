<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordSetupService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function __construct(protected PasswordSetupService $passwordSetup) {}

    public function forgot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if ($user && ! $user->isAdmin()) {
            $this->passwordSetup->sendSetupLink($user);
        }

        return response()->json([
            'message' => 'إذا كان البريد مسجلاً لدينا، أرسلنا رابط تعيين كلمة المرور.',
        ]);
    }

    public function validateToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user || ! Password::broker()->tokenExists($user, $validated['token'])) {
            throw ValidationException::withMessages([
                'token' => ['الرابط منتهٍ أو غير صالح.'],
            ]);
        }

        return response()->json(['ok' => true]);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = null;

        $status = Password::broker()->reset(
            $validated,
            function (User $resetUser, string $password) use (&$user) {
                $resetUser->forceFill([
                    'password' => Hash::make($password),
                    'must_set_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($resetUser));

                $user = $resetUser;
            }
        );

        if ($status !== Password::PASSWORD_RESET || ! $user) {
            throw ValidationException::withMessages([
                'token' => ['الرابط منتهٍ أو غير صالح.'],
            ]);
        }

        $token = $user->createToken('dashboard')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->toDashboardArray(),
        ]);
    }
}
