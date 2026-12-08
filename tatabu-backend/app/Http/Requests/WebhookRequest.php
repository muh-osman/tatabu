<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $secret = (string) config('services.salla.webhook_secret');

        if ($secret !== '' && hash_equals($secret, (string) $this->header('Authorization'))) {
            return true;
        }

        $signature = (string) $this->header('X-Salla-Signature');
        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $this->getContent(), $secret), $signature);
    }

    public function rules(): array
    {
        return [
            'event' => ['required'],
            'merchant' => ['required'],
            'data' => ['required'],
        ];
    }
}
