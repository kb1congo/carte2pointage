<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Codes de comptes du grand livre (ARCHITECTURE §6).
 * Les comptes de carte sont créés à la première écriture de la carte.
 */
final class LedgerAccountCode
{
    public const MTN_COLLECTIONS = 'mtn:collections';

    private function __construct()
    {
    }

    public static function cardSavings(int $cardId): string
    {
        return sprintf('card:%d:savings', $cardId);
    }

    public static function cardCredit(int $cardId): string
    {
        return sprintf('card:%d:credit', $cardId);
    }

    public static function isCardAccount(string $code): bool
    {
        return str_starts_with($code, 'card:');
    }

    /**
     * Identifiant de carte porté par un code de compte de carte, null sinon.
     */
    public static function cardIdFromAccountCode(string $code): ?int
    {
        if (!preg_match('/^card:(\d+):(savings|credit)$/', $code, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }
}
