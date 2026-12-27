<?php

declare(strict_types=1);

namespace App\Domain\Card;

final class CardStatus
{
    public const ACTIVE = 'active';
    public const COMPLETE = 'complete';
    public const DORMANT = 'dormant';
    public const CLOSED = 'closed';
    public const RENEWED = 'renewed';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::ACTIVE, self::COMPLETE, self::DORMANT, self::CLOSED, self::RENEWED];
    }

    /**
     * Cartes comptées dans la limite des cartes ouvertes non complètes.
     *
     * @return list<string>
     */
    public static function openIncompleteStatuses(): array
    {
        return [self::ACTIVE, self::DORMANT];
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, [self::CLOSED, self::RENEWED], true);
    }
}
