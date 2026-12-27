<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class Schedule
{
    /**
     * @param list<\DateTimeImmutable> $dueDates
     */
    public function __construct(
        public \DateTimeImmutable $startDate,
        public \DateTimeImmutable $endDate,
        public array $dueDates,
    ) {
    }

    public function count(): int
    {
        return count($this->dueDates);
    }
}
