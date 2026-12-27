<?php

declare(strict_types=1);

namespace App\Domain\Card;

final class ScheduleCalculator
{
    public function calculateEndDate(string $duration, \DateTimeImmutable $startDate): \DateTimeImmutable
    {
        $start = CardDate::normalize($startDate);
        CardScheduleRules::assertAllowed($duration, CardScheduleRules::allowedFrequencies($duration)[0]);

        $days = CardScheduleRules::durationDays($duration);
        if (null !== $days) {
            return CardDate::addDays($start, $days);
        }

        return CardDate::addMonths($start, CardScheduleRules::durationMonths($duration));
    }

    public function calculate(string $duration, string $frequency, \DateTimeImmutable $startDate): Schedule
    {
        CardScheduleRules::assertAllowed($duration, $frequency);

        $start = CardDate::normalize($startDate);
        $end = $this->calculateEndDate($duration, $start);
        $days = CardDate::daysBetween($start, $end);
        $dueDates = [];

        if (CardScheduleRules::FREQUENCY_DAILY === $frequency) {
            for ($day = 1; $day <= $days; ++$day) {
                $dueDates[] = CardDate::addDays($start, $day);
            }
        } elseif (CardScheduleRules::FREQUENCY_WEEKLY === $frequency) {
            $count = (int) ceil($days / 7);
            for ($index = 1; $index < $count; ++$index) {
                $dueDates[] = CardDate::addDays($start, 7 * $index);
            }
            $dueDates[] = $end;
        } elseif (CardScheduleRules::FREQUENCY_MONTHLY === $frequency) {
            $months = CardScheduleRules::durationMonths($duration);
            for ($month = 1; $month <= $months; ++$month) {
                $dueDates[] = CardDate::addMonths($start, $month);
            }
        } else {
            throw new InvalidCardRuleException(sprintf('Fréquence invalide : %s.', $frequency));
        }

        return new Schedule($start, $end, $dueDates);
    }
}
