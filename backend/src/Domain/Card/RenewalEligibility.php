<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class RenewalEligibility
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public bool $eligible,
        public array $reasons,
    ) {
    }
}
