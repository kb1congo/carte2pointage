<?php

declare(strict_types=1);

namespace App\Provider\Payment;

/**
 * Statuts normalisés d'un paiement côté fournisseur.
 */
final class ProviderStatus
{
    public const PENDING = 'pending';
    public const SUCCESSFUL = 'successful';
    public const FAILED = 'failed';
    public const TIMEOUT = 'timeout';
    public const NOT_FOUND = 'not_found';
    public const UNKNOWN = 'unknown';

    private function __construct()
    {
    }

    public static function fromProviderStatus(string $rawStatus): string
    {
        return match (strtoupper(trim($rawStatus))) {
            'PENDING' => self::PENDING,
            'SUCCESSFUL' => self::SUCCESSFUL,
            'FAILED' => self::FAILED,
            'TIMEOUT' => self::TIMEOUT,
            default => self::UNKNOWN,
        };
    }
}
