<?php

namespace App\Services;

use App\Mail\PasswordSetupMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

class PasswordSetupService
{
    public function sendSetupLink(User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $token = Password::broker()->createToken($user);

        Mail::to($user->email)->send(new PasswordSetupMail(
            user: $user,
            token: $token,
        ));
    }

    public function setupUrl(User $user, string $token): string
    {
        $frontendUrl = rtrim(config('tatabu.frontend_url', 'https://tatabu.io'), '/');

        return $frontendUrl.'/set-password?'.http_build_query([
            'email' => $user->email,
            'token' => $token,
        ]);
    }
}
