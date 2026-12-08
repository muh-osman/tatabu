<?php

namespace App\Services\TikTok;

use RuntimeException;

class TikTokApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $tiktokCode = 0,
        public readonly mixed $payload = null,
    ) {
        parent::__construct($message);
    }
}
