<?php

namespace App\Mail;

use App\Models\User;
use App\Services\PasswordSetupService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordSetupMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $setupUrl;

    public function __construct(
        public User $user,
        public string $token,
    ) {
        $this->setupUrl = app(PasswordSetupService::class)->setupUrl($user, $token);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'تتبع — عيّن كلمة مرور لوحة التحكم',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.password-setup',
        );
    }
}
