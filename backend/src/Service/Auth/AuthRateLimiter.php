<?php

namespace App\Service\Auth;

use App\Exception\ApiException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class AuthRateLimiter
{
    public function __construct(
        private readonly RateLimiterFactoryInterface $registerLimiter,
        private readonly RateLimiterFactoryInterface $verifyOtpLimiter,
        private readonly RateLimiterFactoryInterface $loginLimiter,
        private readonly RateLimiterFactoryInterface $resendOtpLimiter,
    ) {
    }

    public function consume(string $action, string $key): void
    {
        $factory = match ($action) {
            'register' => $this->registerLimiter,
            'verify_otp' => $this->verifyOtpLimiter,
            'login' => $this->loginLimiter,
            'resend_otp' => $this->resendOtpLimiter,
            default => throw new \InvalidArgumentException(sprintf('Limiteur inconnu : %s', $action)),
        };

        $limit = $factory->create($key)->consume(1);
        if ($limit->isAccepted()) {
            return;
        }

        $retryAfter = $limit->getRetryAfter();

        throw new ApiException(429, 'Trop de tentatives. Veuillez réessayer plus tard.', [
            'retry_after' => $retryAfter?->getTimestamp(),
        ]);
    }
}
