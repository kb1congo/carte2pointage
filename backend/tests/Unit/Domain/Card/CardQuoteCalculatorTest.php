<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Card;

use App\Domain\Card\CardQuoteCalculator;
use App\Domain\Card\InvalidCardRuleException;
use PHPUnit\Framework\TestCase;

final class CardQuoteCalculatorTest extends TestCase
{
    private CardQuoteCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new CardQuoteCalculator();
    }

    public function testWeekAtMinimumProducesFixedInstallmentAndAdjustedTarget(): void
    {
        $quote = $this->calculator->calculate(1000, 7);

        self::assertSame(1000, $quote->requestedTargetAmount);
        self::assertSame(7, $quote->installmentCount);
        self::assertSame(143, $quote->installmentAmount);
        self::assertSame(1001, $quote->baseTargetAmount);
        self::assertSame(0, $quote->carriedAmount);
        self::assertSame(1001, $quote->targetAmount);
        self::assertSame(1, $quote->difference);
    }

    public function testMonthMinimumProducesCeilingRounding(): void
    {
        $quote = $this->calculator->calculate(5000, 31);

        self::assertSame(162, $quote->installmentAmount);
        self::assertSame(5022, $quote->baseTargetAmount);
        self::assertSame(5022, $quote->targetAmount);
        self::assertSame(22, $quote->difference);
    }

    public function testYearDailyMinimumProducesFourteenPerInstallment(): void
    {
        $quote = $this->calculator->calculate(5000, 365);

        self::assertSame(14, $quote->installmentAmount);
        self::assertSame(5110, $quote->baseTargetAmount);
        self::assertSame(110, $quote->difference);
    }

    public function testExactMultipleHasNoDifference(): void
    {
        $quote = $this->calculator->calculate(700, 7);

        self::assertSame(100, $quote->installmentAmount);
        self::assertSame(700, $quote->targetAmount);
        self::assertSame(0, $quote->difference);
    }

    public function testCarriedAmountIsAddedToTargetWithoutChangingInstallments(): void
    {
        $quote = $this->calculator->calculate(1000, 7, 970);

        self::assertSame(143, $quote->installmentAmount);
        self::assertSame(1001, $quote->baseTargetAmount);
        self::assertSame(970, $quote->carriedAmount);
        self::assertSame(1971, $quote->targetAmount);
    }

    public function testNonPositiveRequestedAmountIsRejected(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(0, 7);
    }

    public function testNonPositiveInstallmentCountIsRejected(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(1000, 0);
    }
}
