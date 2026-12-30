<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Payment;

use App\Domain\Payment\LedgerAccountCode;
use App\Domain\Payment\LedgerEntryLine;
use App\Domain\Payment\LedgerPosting;
use PHPUnit\Framework\TestCase;

final class LedgerPostingTest extends TestCase
{
    public function testConfirmedPaymentDebitsCollectionsAndCreditsCard(): void
    {
        $posting = LedgerPosting::forConfirmedPayment(7, 300, 300, 0);

        self::assertSame(300, $posting->totalDebit());
        self::assertSame(300, $posting->totalCredit());
        self::assertCount(2, $posting->lines);
        self::assertSame(LedgerAccountCode::MTN_COLLECTIONS, $posting->lines[0]->accountCode);
        self::assertSame(LedgerEntryLine::DEBIT, $posting->lines[0]->direction);
        self::assertSame(LedgerAccountCode::cardSavings(7), $posting->lines[1]->accountCode);
        self::assertSame(LedgerEntryLine::CREDIT, $posting->lines[1]->direction);
    }

    public function testSurplusIsCreditedToTheCardCreditAccount(): void
    {
        $posting = LedgerPosting::forConfirmedPayment(7, 500, 300, 200);

        self::assertSame(500, $posting->totalDebit());
        self::assertSame(500, $posting->totalCredit());
        self::assertCount(3, $posting->lines);
        self::assertSame(LedgerAccountCode::cardCredit(7), $posting->lines[2]->accountCode);
        self::assertSame(200, $posting->lines[2]->amount);
    }

    public function testPostingMustBeBalanced(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LedgerPosting([
            new LedgerEntryLine(LedgerAccountCode::MTN_COLLECTIONS, LedgerEntryLine::DEBIT, 300, 'encaissement'),
            new LedgerEntryLine(LedgerAccountCode::cardSavings(7), LedgerEntryLine::CREDIT, 299, 'epargne'),
        ]);
    }

    public function testAllocatedAndCreditPartsMustSumToTheAmount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LedgerPosting::forConfirmedPayment(7, 300, 250, 200);
    }

    public function testLineAmountMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new LedgerEntryLine(LedgerAccountCode::MTN_COLLECTIONS, LedgerEntryLine::DEBIT, 0, 'encaissement');
    }

    public function testAccountCodesAreDerivedFromCardIdentifier(): void
    {
        self::assertSame('card:12:savings', LedgerAccountCode::cardSavings(12));
        self::assertSame('card:12:credit', LedgerAccountCode::cardCredit(12));
        self::assertSame(12, LedgerAccountCode::cardIdFromAccountCode('card:12:savings'));
        self::assertNull(LedgerAccountCode::cardIdFromAccountCode(LedgerAccountCode::MTN_COLLECTIONS));
    }
}
