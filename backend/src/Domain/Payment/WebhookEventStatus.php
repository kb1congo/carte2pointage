<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Statuts de traitement des événements webhook reçus.
 */
final class WebhookEventStatus
{
    public const RECEIVED = 'received';
    public const PROCESSED = 'processed';
    public const IGNORED = 'ignored';
    public const FAILED = 'failed';
    public const ANOMALY = 'anomaly';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::RECEIVED, self::PROCESSED, self::IGNORED, self::FAILED, self::ANOMALY];
    }
}
