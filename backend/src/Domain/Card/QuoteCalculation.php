<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class QuoteCalculation
{
    public function __construct(
        public int $requestedTargetAmount,
        public int $installmentCount,
        public int $installmentAmount,
        public int $baseTargetAmount,
        public int $carriedAmount,
        public int $targetAmount,
        public int $difference,
    ) {
    }
}
