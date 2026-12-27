<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class AllocationResult
{
    /**
     * @param list<AllocationLine> $lines
     */
    public function __construct(
        public array $lines,
        public int $allocatedAmount,
        public int $creditAddedAmount,
        public int $minimumPaymentAmount,
        public bool $cardComplete,
    ) {
    }
}
