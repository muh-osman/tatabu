<?php

namespace Tests\Feature;

use App\Mail\PasswordSetupMail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_mail_for_merchant(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'merchant@example.com',
            'must_set_password' => true,
        ]);

        $store = Store::factory()->create();
        $store->users()->attach($user);

        $response = $this->postJson('/api/password/forgot', [
            'email' => 'merchant@example.com',
        ]);

        $response->assertOk();
        Mail::assertSent(PasswordSetupMail::class, fn (PasswordSetupMail $mail) => $mail->hasTo('merchant@example.com'));
    }

    public function test_forgot_password_does_not_reveal_missing_email(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/password/forgot', [
            'email' => 'missing@example.com',
        ]);

        $response->assertOk()->assertJson([
            'message' => 'إذا كان البريد مسجلاً لدينا، أرسلنا رابط تعيين كلمة المرور.',
        ]);

        Mail::assertNothingSent();
    }

    public function test_forgot_password_skips_admin_accounts(): void
    {
        Mail::fake();

        $this->postJson('/api/password/forgot', [
            'email' => 'admin@tatabu.io',
        ])->assertOk();

        Mail::assertNothingSent();
    }

    public function test_reset_password_logs_user_in_automatically(): void
    {
        $user = User::factory()->create([
            'email' => 'merchant@example.com',
            'must_set_password' => true,
        ]);

        $store = Store::factory()->create(['salla_store_id' => 123456]);
        $store->users()->attach($user);

        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/password/reset', [
            'email' => 'merchant@example.com',
            'token' => $token,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user']);

        $user->refresh();
        $this->assertFalse($user->must_set_password);
        $this->assertTrue(Hash::check('newpassword123', $user->password));
    }

    public function test_reset_password_rejects_invalid_token(): void
    {
        User::factory()->create(['email' => 'merchant@example.com']);

        $response = $this->postJson('/api/password/reset', [
            'email' => 'merchant@example.com',
            'token' => 'invalid-token',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertUnprocessable();
    }

    public function test_validate_token_accepts_fresh_token(): void
    {
        $user = User::factory()->create(['email' => 'merchant@example.com']);
        $token = Password::broker()->createToken($user);

        $this->getJson('/api/password/reset/validate?email=merchant@example.com&token='.$token)
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
