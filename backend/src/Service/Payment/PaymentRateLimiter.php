<?php

namespace App\Service\Payment;

use App\Exception\ApiException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class PaymentRateLimiter
{
    public function __construct(
        private readonly RateLimiterFactoryInterface $createLimiter,
        private readonly RateLimiterFactoryInterface $webhookLimiter,
    ) {
    }

    public function consume(string $action, string $key): void
    {
        $factory = match ($action) {
            'payment_create' => $this->createLimiter,
            'payment_webhook' => $this->webhookLimiter,
            default => throw new \InvalidArgumentException(sprintf('Limiteur inconnu : %s', $action)),
        };

        $limit = $factory->create($key)->consume(1);
        if ($limit->isAccepted()) {
            return;
        }

        throw new ApiException(429, 'Trop de tentatives. Veuillez réessayer plus tard.', [
            'retry_after' => $limit->getRetryAfter()?->getTimestamp(),
        ]);
    }
}
