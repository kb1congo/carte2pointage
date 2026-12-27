<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Card;

use App\Domain\Card\CardOrigin;
use App\Domain\Card\FeeCalculator;
use PHPUnit\Framework\TestCase;

final class FeeCalculatorTest extends TestCase
{
    private FeeCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new FeeCalculator();
    }

    public function testInitialCardOnTimeUsesThreePercentRoundedUp(): void
    {
        $fee = $this->calculator->calculate(1001, FeeCalculator::RATE_INITIAL_ON_TIME);

        self::assertSame(300, $fee->rateBasisPoints);
        self::assertSame(31, $fee->feeAmount);
        self::assertSame(970, $fee->netAmount);
    }

    public function testInitialCardEarlyUsesThreePointFivePercent(): void
    {
        $rate = $this->calculator->rateBasisPoints(CardOrigin::INITIAL, false, true);
        $fee = $this->calculator->calculate(1001, $rate);

        self::assertSame(350, $rate);
        self::assertSame(36, $fee->feeAmount);
        self::assertSame(965, $fee->netAmount);
    }

    public function testRenewedCardOnTimeIsFree(): void
    {
        $rate = $this->calculator->rateBasisPoints(CardOrigin::RENEWED, true, true);

        self::assertSame(0, $rate);
        self::assertSame(0, $this->calculator->calculate(1971, $rate)->feeAmount);
    }

    public function testRenewedCardEarlyUsesThreePointFivePercentOnCarriedAmount(): void
    {
        $closure = $this->calculator->calculateClosure(
            paidAmount: 429,
            carriedAmount: 970,
            creditBalance: 50,
            origin: CardOrigin::RENEWED,
            termReached: false,
            allInstallmentsPaid: false,
        );

        self::assertSame(1399, $closure->basisAmount);
        self::assertSame(350, $closure->rateBasisPoints);
        self::assertSame(49, $closure->feeAmount);
        self::assertSame(1350, $closure->netSavingsAmount);
        self::assertSame(50, $closure->creditBalanceAmount);
        self::assertSame(1400, $closure->totalRestitutedAmount);
    }

    public function testClosureOnTimeAddsCreditBalanceWithoutFee(): void
    {
        $closure = $this->calculator->calculateClosure(
            paidAmount: 1001,
            carriedAmount: 970,
            creditBalance: 50,
            origin: CardOrigin::RENEWED,
            termReached: true,
            allInstallmentsPaid: true,
        );

        self::assertSame(1971, $closure->basisAmount);
        self::assertSame(0, $closure->feeAmount);
        self::assertSame(1971, $closure->netSavingsAmount);
        self::assertSame(50, $closure->creditBalanceAmount);
        self::assertSame(2021, $closure->totalRestitutedAmount);
    }

    public function testInitialCardTermReachedButIncompleteStaysAtThreePointFivePercent(): void
    {
        $rate = $this->calculator->rateBasisPoints(CardOrigin::INITIAL, true, false);

        self::assertSame(350, $rate);
    }
}
