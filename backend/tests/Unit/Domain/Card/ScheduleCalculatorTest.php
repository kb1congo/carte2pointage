<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Card;

use App\Domain\Card\CardDate;
use App\Domain\Card\CardScheduleRules;
use App\Domain\Card\InvalidCardRuleException;
use App\Domain\Card\ScheduleCalculator;
use PHPUnit\Framework\TestCase;

final class ScheduleCalculatorTest extends TestCase
{
    private ScheduleCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new ScheduleCalculator();
    }

    public function testWeekIsAlwaysSevenDailyInstallments(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_WEEK,
            CardScheduleRules::FREQUENCY_DAILY,
            CardDate::fromString('2027-01-01'),
        );

        self::assertSame('2027-01-01', CardDate::format($schedule->startDate));
        self::assertSame('2027-01-08', CardDate::format($schedule->endDate));
        self::assertCount(7, $schedule->dueDates);
        self::assertSame('2027-01-02', CardDate::format($schedule->dueDates[0]));
        self::assertSame('2027-01-08', CardDate::format($schedule->dueDates[6]));
    }

    public function testMonthDailyOnNonLeapFebruary(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_MONTH,
            CardScheduleRules::FREQUENCY_DAILY,
            CardDate::fromString('2027-01-31'),
        );

        self::assertSame('2027-02-28', CardDate::format($schedule->endDate));
        self::assertCount(28, $schedule->dueDates);
        self::assertSame('2027-02-01', CardDate::format($schedule->dueDates[0]));
        self::assertSame('2027-02-28', CardDate::format($schedule->dueDates[27]));
    }

    public function testMonthDailyOnLeapFebruary(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_MONTH,
            CardScheduleRules::FREQUENCY_DAILY,
            CardDate::fromString('2028-01-31'),
        );

        self::assertSame('2028-02-29', CardDate::format($schedule->endDate));
        self::assertCount(29, $schedule->dueDates);
    }

    public function testMonthWeeklyWithIncompleteLastPeriod(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_MONTH,
            CardScheduleRules::FREQUENCY_WEEKLY,
            CardDate::fromString('2027-01-30'),
        );

        self::assertSame('2027-02-28', CardDate::format($schedule->endDate));
        self::assertSame(
            ['2027-02-06', '2027-02-13', '2027-02-20', '2027-02-27', '2027-02-28'],
            array_map(CardDate::format(...), $schedule->dueDates),
        );
    }

    public function testMonthWeeklyOnExactFourWeeks(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_MONTH,
            CardScheduleRules::FREQUENCY_WEEKLY,
            CardDate::fromString('2027-01-31'),
        );

        self::assertSame(
            ['2027-02-07', '2027-02-14', '2027-02-21', '2027-02-28'],
            array_map(CardDate::format(...), $schedule->dueDates),
        );
    }

    public function testMonthlyScheduleIsAnchoredOnStartDateWithoutDrift(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_THREE_MONTHS,
            CardScheduleRules::FREQUENCY_MONTHLY,
            CardDate::fromString('2027-01-31'),
        );

        self::assertSame('2027-04-30', CardDate::format($schedule->endDate));
        self::assertSame(
            ['2027-02-28', '2027-03-31', '2027-04-30'],
            array_map(CardDate::format(...), $schedule->dueDates),
        );
    }

    public function testYearMonthlyHandlesLeapDay(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_YEAR,
            CardScheduleRules::FREQUENCY_MONTHLY,
            CardDate::fromString('2028-02-29'),
        );

        self::assertSame('2029-02-28', CardDate::format($schedule->endDate));
        self::assertCount(12, $schedule->dueDates);
        self::assertSame('2028-03-29', CardDate::format($schedule->dueDates[0]));
        self::assertSame('2029-01-29', CardDate::format($schedule->dueDates[10]));
        self::assertSame('2029-02-28', CardDate::format($schedule->dueDates[11]));
    }

    public function testYearWeeklyHasFiftyThreeInstallments(): void
    {
        $schedule = $this->calculator->calculate(
            CardScheduleRules::DURATION_YEAR,
            CardScheduleRules::FREQUENCY_WEEKLY,
            CardDate::fromString('2027-01-01'),
        );

        self::assertSame('2028-01-01', CardDate::format($schedule->endDate));
        self::assertCount(53, $schedule->dueDates);
        self::assertSame('2027-12-31', CardDate::format($schedule->dueDates[51]));
        self::assertSame('2028-01-01', CardDate::format($schedule->dueDates[52]));
    }

    public function testWeekDurationOnlyAllowsDailyFrequency(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(
            CardScheduleRules::DURATION_WEEK,
            CardScheduleRules::FREQUENCY_WEEKLY,
            CardDate::fromString('2027-01-01'),
        );
    }

    public function testMonthDurationDoesNotAllowMonthlyFrequency(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(
            CardScheduleRules::DURATION_MONTH,
            CardScheduleRules::FREQUENCY_MONTHLY,
            CardDate::fromString('2027-01-01'),
        );
    }

    public function testUnsupportedQuarterlyFrequencyIsRejected(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate('3_months', 'quarterly', CardDate::fromString('2027-01-01'));
    }

    public function testUnknownDurationIsRejected(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate('2_weeks', CardScheduleRules::FREQUENCY_DAILY, CardDate::fromString('2027-01-01'));
    }

    public function testTodayIsComputedInBrazzavilleTimezone(): void
    {
        $expected = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Brazzaville')))->format('Y-m-d');

        self::assertSame($expected, CardDate::format(CardDate::today()));
    }

    public function testAddDaysAndAddMonthsClampToMonthEnd(): void
    {
        self::assertSame('2028-02-29', CardDate::format(CardDate::addMonths(CardDate::fromString('2028-01-31'), 1)));
        self::assertSame('2029-02-28', CardDate::format(CardDate::addMonths(CardDate::fromString('2028-02-29'), 12)));
        self::assertSame('2027-01-08', CardDate::format(CardDate::addDays(CardDate::fromString('2027-01-01'), 7)));
    }
}
