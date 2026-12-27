<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Card;

use App\Domain\Card\CardDate;
use App\Domain\Card\CardOrigin;
use App\Domain\Card\CardStatus;
use App\Domain\Card\InstallmentSnapshot;
use App\Domain\Card\InvalidCardRuleException;
use App\Domain\Card\RenewalCalculator;
use PHPUnit\Framework\TestCase;

final class RenewalCalculatorTest extends TestCase
{
    private RenewalCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new RenewalCalculator();
    }

    /**
     * @return list<InstallmentSnapshot>
     */
    private function paidWeekInstallments(): array
    {
        $installments = [];
        for ($i = 1; $i <= 7; ++$i) {
            $installments[] = new InstallmentSnapshot($i, 143, 143);
        }

        return $installments;
    }

    public function testEligibilityRequiresCompleteStatusAndEndDateReached(): void
    {
        $endDate = CardDate::fromString('2027-01-08');

        self::assertTrue($this->calculator->eligibility(CardStatus::COMPLETE, $endDate, $endDate)->eligible);
        self::assertFalse($this->calculator->eligibility(CardStatus::COMPLETE, $endDate, CardDate::fromString('2027-01-07'))->eligible);
        self::assertFalse($this->calculator->eligibility(CardStatus::ACTIVE, $endDate, $endDate)->eligible);
        self::assertFalse($this->calculator->eligibility(CardStatus::CLOSED, $endDate, $endDate)->eligible);
        self::assertFalse($this->calculator->eligibility(CardStatus::RENEWED, $endDate, $endDate)->eligible);
    }

    public function testInitialCardRenewalExampleMatchesDecision(): void
    {
        $quote = $this->calculator->calculate(
            oldOrigin: CardOrigin::INITIAL,
            oldStatus: CardStatus::COMPLETE,
            oldEndDate: CardDate::fromString('2027-01-08'),
            installments: $this->paidWeekInstallments(),
            carriedOldAmount: 0,
            creditOldAmount: 50,
            effectiveDate: CardDate::fromString('2027-01-08'),
        );

        self::assertSame(1001, $quote->paidOldAmount);
        self::assertSame(0, $quote->carriedOldAmount);
        self::assertSame(1001, $quote->basisAmount);
        self::assertSame(300, $quote->feeRateBasisPoints);
        self::assertSame(31, $quote->feeAmount);
        self::assertSame(970, $quote->carriedNewAmount);
        self::assertSame(1001, $quote->baseNewAmount);
        self::assertSame(1971, $quote->targetNewAmount);
        self::assertSame(50, $quote->creditTransferredAmount);
        self::assertSame(2021, $quote->totalValueAtTermAmount);
        self::assertSame('2027-01-08', CardDate::format($quote->effectiveDate));
    }

    public function testSecondRenewalIsFreeAndIncludesPreviousCarriedAmount(): void
    {
        $quote = $this->calculator->calculate(
            oldOrigin: CardOrigin::RENEWED,
            oldStatus: CardStatus::COMPLETE,
            oldEndDate: CardDate::fromString('2027-01-15'),
            installments: $this->paidWeekInstallments(),
            carriedOldAmount: 970,
            creditOldAmount: 50,
            effectiveDate: CardDate::fromString('2027-01-16'),
        );

        self::assertSame(1971, $quote->basisAmount);
        self::assertSame(0, $quote->feeRateBasisPoints);
        self::assertSame(0, $quote->feeAmount);
        self::assertSame(1971, $quote->carriedNewAmount);
        self::assertSame(1001, $quote->baseNewAmount);
        self::assertSame(2972, $quote->targetNewAmount);
        self::assertSame(3022, $quote->totalValueAtTermAmount);
    }

    public function testIncompleteInstallmentsCannotBeRenewed(): void
    {
        $installments = $this->paidWeekInstallments();
        $installments[6] = new InstallmentSnapshot(7, 143, 100);

        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(
            CardOrigin::INITIAL,
            CardStatus::COMPLETE,
            CardDate::fromString('2027-01-08'),
            $installments,
            0,
            0,
            CardDate::fromString('2027-01-08'),
        );
    }

    public function testRenewalBeforeEndDateIsRefused(): void
    {
        $this->expectException(InvalidCardRuleException::class);
        $this->calculator->calculate(
            CardOrigin::INITIAL,
            CardStatus::COMPLETE,
            CardDate::fromString('2027-01-08'),
            $this->paidWeekInstallments(),
            0,
            0,
            CardDate::fromString('2027-01-07'),
        );
    }
}
