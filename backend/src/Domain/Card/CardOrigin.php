<?php

declare(strict_types=1);

namespace App\Domain\Card;

final class CardOrigin
{
    public const INITIAL = 'initial';
    public const RENEWED = 'renewed';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::INITIAL, self::RENEWED];
    }
}
