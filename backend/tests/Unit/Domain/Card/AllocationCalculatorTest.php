<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Card;

use App\Domain\Card\AllocationCalculator;
use App\Domain\Card\CardStatus;
use App\Domain\Card\InstallmentSnapshot;
use App\Domain\Card\InstallmentStatus;
use App\Domain\Card\InvalidCardRuleException;
use PHPUnit\Framework\TestCase;

final class AllocationCalculatorTest extends TestCase
{
    private AllocationCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new AllocationCalculator();
    }

    public function testPaymentIsAllocatedToOldestUnpaidInstallment(): void
    {
        $result = $this->calculator->calculate(
            CardStatus::ACTIVE,
            [new InstallmentSnapshot(1, 500), new InstallmentSnapshot(2, 500)],
            500,
        );

        self::assertCount(1, $result->lines);
        self::assertSame(1, $result->lines[0]->position);
        self::assertSame(500, $result->lines[0]->allocatedAmount);
        self::assertSame(InstallmentStatus::PAID, $result->lines[0]->newStatus);
        self::assertSame(0, $result->creditAddedAmount);
        self::assertFalse($result->cardComplete);
    }

    public function testPaymentCanLeaveAnInstallmentPartiallyPaid(): void
    {
        $result = $this->calculator->calculate(
            CardStatus::ACTIVE,
            [
                new InstallmentSnapshot(1, 500, 500),
                new InstallmentSnapshot(2, 500),
                new InstallmentSnapshot(3, 500),
            ],
            700,
        );

        self::assertCount(2, $result->lines);
        self::assertSame(InstallmentStatus::PAID, $result->lines[0]->newStatus);
        self::assertSame(500, $result->lines[0]->allocatedAmount);
        self::assertSame(InstallmentStatus::PARTIAL, $result->lines[1]->newStatus);
        self::assertSame(200, $result->lines[1]->newPaidAmount);
        self::assertSame(200, $result->lines[1]->allocatedAmount);
        self::assertSame(700, $result->allocatedAmount);
        self::assertSame(0, $result->creditAddedAmount);
        self::assertFalse($result->cardComplete);
    }

    public function testOverpaymentAfterLastInstallmentBecomesCredit(): void
    {
        $result = $this->calculator->calculate(
            CardStatus::ACTIVE,
            [
                new InstallmentSnapshot(1, 500, 500),
                new InstallmentSnapshot(2, 500, 500),
                new InstallmentSnapshot(3, 500, 200),
            ],
            800,
        );

        self::assertCount(1, $result->lines);
        self::assertSame(300, $result->lines[0]->allocatedAmount);
        self::assertSame(InstallmentStatus::PAID, $result->lines[0]->newStatus);
        self::assertSame(300, $result->allocatedAmount);
        self::assertSame(500, $result->creditAddedAmount);
        self::assertTrue($result->cardComplete);
    }

    public function testFullOverpaymentOfThreeInstallmentsKeepsAccountingInvariant(): void
    {
        $result = $this->calculator->calculate(
            CardStatus::ACTIVE,
            [
                new InstallmentSnapshot(1, 500),
                new InstallmentSnapshot(2, 500),
                new InstallmentSnapshot(3, 500),
            ],
            2000,
        );

        self::assertSame(1500, $result->allocatedAmount);
        self::assertSame(500, $result->creditAddedAmount);
        self::assertSame(2000, $result->allocatedAmount + $result->creditAddedAmount);
        self::assertCount(3, $result->lines);
        self::assertTrue($result->cardComplete);
    }

    public function testPaymentBelowOldestRemainingDueIsRefused(): void
    {
        try {
            $this->calculator->calculate(
                CardStatus::ACTIVE,
                [new InstallmentSnapshot(1, 500, 200), new InstallmentSnapshot(2, 500)],
                299,
            );
            self::fail('Le paiement inférieur au minimum aurait dû être refusé.');
        } catch (InvalidCardRuleException $exception) {
            self::assertSame(300, $exception->details['minimum_payment_amount']);
        }
    }

    public function testDormantCardAcceptsPayment(): void
    {
        $result = $this->calculator->calculate(
            CardStatus::DORMANT,
            [new InstallmentSnapshot(1, 500)],
            500,
        );

        self::assertTrue($result->cardComplete);
    }

    public function testCompleteCardRefusesPayment(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(CardStatus::COMPLETE, [new InstallmentSnapshot(1, 500, 500)], 500);
    }

    public function testClosedCardRefusesPayment(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(CardStatus::CLOSED, [new InstallmentSnapshot(1, 500)], 500);
    }

    public function testZeroPaymentIsRefused(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(CardStatus::ACTIVE, [new InstallmentSnapshot(1, 500)], 0);
    }
}
