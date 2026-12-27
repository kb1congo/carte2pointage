<?php

declare(strict_types=1);

namespace App\Domain\Card;

/**
 * Date métier sans heure. Les dates métier sont des jours calendaires locaux
 * (Africa/Brazzaville) ; elles sont représentées en interne par un
 * DateTimeImmutable à minuit UTC afin que les comparaisons soient stables.
 */
final class CardDate
{
    public const TIMEZONE = 'Africa/Brazzaville';

    private function __construct()
    {
    }

    public static function today(): \DateTimeImmutable
    {
        $localNow = new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));

        return self::fromString($localNow->format('Y-m-d'));
    }

    public static function fromString(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if (false === $parsed || $parsed->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException(sprintf('Date invalide : %s.', $date));
        }

        return $parsed;
    }

    public static function normalize(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return self::fromString($date->format('Y-m-d'));
    }

    public static function format(\DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d');
    }

    public static function addDays(\DateTimeImmutable $date, int $days): \DateTimeImmutable
    {
        $normalized = self::normalize($date);
        if (0 === $days) {
            return $normalized;
        }

        return $normalized->modify(sprintf('%+d days', $days)) ?: throw new \RuntimeException('Calcul de date impossible.');
    }

    /**
     * Ajoute des mois calendaires en ancrant sur le jour de départ et en
     * ramenant au dernier jour du mois cible si le jour n'existe pas.
     */
    public static function addMonths(\DateTimeImmutable $date, int $months): \DateTimeImmutable
    {
        $normalized = self::normalize($date);
        $day = (int) $normalized->format('j');
        $month = (int) $normalized->format('n');
        $year = (int) $normalized->format('Y');

        $totalMonths = ($year * 12) + ($month - 1) + $months;
        $targetYear = intdiv($totalMonths, 12);
        $targetMonth = ($totalMonths % 12) + 1;

        $firstOfMonth = self::fromString(sprintf('%04d-%02d-01', $targetYear, $targetMonth));
        $lastDay = (int) $firstOfMonth->format('t');
        $targetDay = min($day, $lastDay);

        return self::fromString(sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay));
    }

    public static function daysBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        return (int) self::normalize($start)->diff(self::normalize($end))->days * (self::normalize($end) >= self::normalize($start) ? 1 : -1);
    }
}
