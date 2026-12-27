<?php

namespace App\Service\Auth;

final class OtpService
{
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly string $appSecret,
    ) {
    }

    public function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function hash(string $code): string
    {
        return hash_hmac('sha256', $code, $this->appSecret);
    }

    public function verify(string $code, string $hash): bool
    {
        return hash_equals($hash, $this->hash($code));
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('+%d minutes', self::TTL_MINUTES));
    }
}
