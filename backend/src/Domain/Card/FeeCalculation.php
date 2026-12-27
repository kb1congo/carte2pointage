<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class FeeCalculation
{
    public function __construct(
        public int $basisAmount,
        public int $rateBasisPoints,
        public int $feeAmount,
        public int $netAmount,
    ) {
    }
}
