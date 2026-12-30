<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Payment;

use App\Domain\Card\CardStatus;
use App\Domain\Card\InstallmentSnapshot;
use App\Domain\Payment\InvalidPaymentRuleException;
use App\Domain\Payment\PaymentRules;
use PHPUnit\Framework\TestCase;

final class PaymentRulesTest extends TestCase
{
    public function testAmountMustBeStrictlyPositive(): void
    {
        PaymentRules::requirePositiveAmount(1);
        self::addToAssertionCount(1);

        $this->expectException(InvalidPaymentRuleException::class);
        PaymentRules::requirePositiveAmount(0);
    }

    public function testOnlyOpenIncompleteCardsAcceptPayment(): void
    {
        PaymentRules::requirePayableCardStatus(CardStatus::ACTIVE);
        PaymentRules::requirePayableCardStatus(CardStatus::DORMANT);
        self::addToAssertionCount(2);

        foreach ([CardStatus::COMPLETE, CardStatus::CLOSED, CardStatus::RENEWED] as $status) {
            try {
                PaymentRules::requirePayableCardStatus($status);
                self::fail(sprintf('Le statut %s devrait refuser un paiement.', $status));
            } catch (InvalidPaymentRuleException $exception) {
                self::assertSame(['card_status' => $status], $exception->details);
            }
        }
    }

    public function testMinimumPaymentIsRemainderOfOldestUnpaidInstallment(): void
    {
        $installments = [
            new InstallmentSnapshot(1, 143, 143),
            new InstallmentSnapshot(2, 143, 43),
            new InstallmentSnapshot(3, 143),
        ];

        self::assertSame(100, PaymentRules::minimumPaymentAmount($installments));
    }

    public function testMinimumPaymentIgnoresInputOrder(): void
    {
        $installments = [
            new InstallmentSnapshot(3, 143),
            new InstallmentSnapshot(1, 143, 43),
            new InstallmentSnapshot(2, 143),
        ];

        self::assertSame(100, PaymentRules::minimumPaymentAmount($installments));
    }

    public function testFullyPaidCardRefusesNewPayment(): void
    {
        $this->expectException(InvalidPaymentRuleException::class);
        PaymentRules::minimumPaymentAmount([
            new InstallmentSnapshot(1, 143, 143),
            new InstallmentSnapshot(2, 143, 143),
        ]);
    }

    public function testCardWithoutInstallmentRefusesPayment(): void
    {
        $this->expectException(InvalidPaymentRuleException::class);
        PaymentRules::minimumPaymentAmount([]);
    }
}
