<?php

declare(strict_types=1);

namespace App\Domain\Card;

final class CardScheduleRules
{
    public const DURATION_WEEK = '1_week';
    public const DURATION_MONTH = '1_month';
    public const DURATION_THREE_MONTHS = '3_months';
    public const DURATION_SIX_MONTHS = '6_months';
    public const DURATION_YEAR = '1_year';

    public const FREQUENCY_DAILY = 'daily';
    public const FREQUENCY_WEEKLY = 'weekly';
    public const FREQUENCY_MONTHLY = 'monthly';

    /**
     * @var array<string, array{duration_months: int|null, duration_days: int|null, label: string}>
     */
    private const DURATIONS = [
        self::DURATION_WEEK => ['duration_months' => null, 'duration_days' => 7, 'label' => '1 semaine'],
        self::DURATION_MONTH => ['duration_months' => 1, 'duration_days' => null, 'label' => '1 mois'],
        self::DURATION_THREE_MONTHS => ['duration_months' => 3, 'duration_days' => null, 'label' => '3 mois'],
        self::DURATION_SIX_MONTHS => ['duration_months' => 6, 'duration_days' => null, 'label' => '6 mois'],
        self::DURATION_YEAR => ['duration_months' => 12, 'duration_days' => null, 'label' => '1 an'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED_FREQUENCIES = [
        self::DURATION_WEEK => [self::FREQUENCY_DAILY],
        self::DURATION_MONTH => [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY],
        self::DURATION_THREE_MONTHS => [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY, self::FREQUENCY_MONTHLY],
        self::DURATION_SIX_MONTHS => [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY, self::FREQUENCY_MONTHLY],
        self::DURATION_YEAR => [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY, self::FREQUENCY_MONTHLY],
    ];

    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function durations(): array
    {
        return array_keys(self::DURATIONS);
    }

    /**
     * @return list<string>
     */
    public static function frequencies(): array
    {
        return [
            self::FREQUENCY_DAILY,
            self::FREQUENCY_WEEKLY,
            self::FREQUENCY_MONTHLY,
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedFrequencies(string $duration): array
    {
        if (!isset(self::ALLOWED_FREQUENCIES[$duration])) {
            throw new \InvalidArgumentException(sprintf('Durée inconnue : %s.', $duration));
        }

        return self::ALLOWED_FREQUENCIES[$duration];
    }

    public static function isAllowed(string $duration, string $frequency): bool
    {
        return isset(self::ALLOWED_FREQUENCIES[$duration])
            && in_array($frequency, self::ALLOWED_FREQUENCIES[$duration], true);
    }

    public static function assertAllowed(string $duration, string $frequency): void
    {
        if (!isset(self::DURATIONS[$duration])) {
            throw new InvalidCardRuleException(sprintf('Durée invalide : %s.', $duration));
        }

        if (!in_array($frequency, self::frequencies(), true)) {
            throw new InvalidCardRuleException(sprintf('Fréquence invalide : %s.', $frequency));
        }

        if (!self::isAllowed($duration, $frequency)) {
            throw new InvalidCardRuleException(sprintf(
                'La fréquence %s n’est pas autorisée pour la durée %s.',
                $frequency,
                $duration,
            ));
        }
    }

    public static function durationMonths(string $duration): int
    {
        if (!isset(self::DURATIONS[$duration])) {
            throw new InvalidCardRuleException(sprintf('Durée invalide : %s.', $duration));
        }

        return self::DURATIONS[$duration]['duration_months'] ?? 0;
    }

    public static function durationDays(string $duration): ?int
    {
        if (!isset(self::DURATIONS[$duration])) {
            throw new InvalidCardRuleException(sprintf('Durée invalide : %s.', $duration));
        }

        return self::DURATIONS[$duration]['duration_days'];
    }

    public static function durationLabel(string $duration): string
    {
        if (!isset(self::DURATIONS[$duration])) {
            throw new InvalidCardRuleException(sprintf('Durée invalide : %s.', $duration));
        }

        return self::DURATIONS[$duration]['label'];
    }

    public static function isWeekDuration(string $duration): bool
    {
        return self::DURATION_WEEK === $duration;
    }
}
