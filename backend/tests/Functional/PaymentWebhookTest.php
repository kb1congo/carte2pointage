<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\PaymentScenario;

final class PaymentWebhookTest extends ApiTestCase
{
    use PaymentScenario;

    public function testWebhookConfirmsOnlyAfterProviderReverification(): void
    {
        $token = $this->createPaymentUser('+242061130001');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $reference = $response['payment']['external_reference'];
        $fake->setSuccessful($reference, 300);

        $this->postWebhook(['referenceId' => $reference, 'status' => 'SUCCESSFUL']);
        self::assertResponseIsSuccessful();
        self::assertSame('confirmed', $this->jsonResponse()['outcome']);

        $this->getJson('/api/payments/'.$paymentId, $token);
        $payment = $this->jsonResponse()['payment'];
        self::assertSame('confirmed', $payment['status']);
        self::assertSame('confirmed', $payment['intent_status']);
        self::assertSame(300, $payment['allocated_amount']);
        self::assertSame(0, $payment['credit_amount']);
        self::assertCount(3, $payment['allocations']);
        self::assertSame(1, $payment['allocations'][0]['position']);
        self::assertSame(143, $payment['allocations'][0]['amount']);
        self::assertSame(14, $payment['allocations'][2]['amount']);
        self::assertNotNull($payment['confirmed_at']);

        $this->getJson('/api/cards/'.$cardId.'/installments', $token);
        $installments = $this->jsonResponse()['installments'];
        self::assertSame(143, $installments[0]['amount_paid']);
        self::assertSame('paid', $installments[0]['status']);
        self::assertSame(143, $installments[1]['amount_paid']);
        self::assertSame('paid', $installments[1]['status']);
        self::assertSame(14, $installments[2]['amount_paid']);
        self::assertSame('partial', $installments[2]['status']);
        self::assertSame(0, $installments[3]['amount_paid']);

        $this->getJson('/api/cards/'.$cardId, $token);
        self::assertSame(300, $this->jsonResponse()['card']['total_paid_amount']);
        self::assertSame('active', $this->jsonResponse()['card']['status']);

        self::assertSame(1, $this->countRows('webhook_events'));
        self::assertSame(3, $this->countRows('payment_allocations'));
        self::assertSame(0, $this->countRows('payment_anomalies'));

        $entries = $this->ledgerEntries();
        self::assertCount(2, $entries);
        self::assertSame(
            [
                ['account' => 'mtn:collections', 'direction' => 'debit', 'amount' => 300],
                ['account' => 'card:'.$cardId.':savings', 'direction' => 'credit', 'amount' => 300],
            ],
            $entries,
        );
    }

    public function testReplayedWebhookIsIgnoredWithoutDoubleAllocation(): void
    {
        $token = $this->createPaymentUser('+242061130002');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $reference = $response['payment']['external_reference'];
        $fake->setSuccessful($reference, 300);

        $body = ['referenceId' => $reference, 'status' => 'SUCCESSFUL'];
        $this->postWebhook($body);
        self::assertSame('confirmed', $this->jsonResponse()['outcome']);

        $this->postWebhook($body);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->jsonResponse()['duplicate']);

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame(300, $this->jsonResponse()['payment']['allocated_amount']);

        self::assertSame(1, $this->countRows('webhook_events'));
        self::assertSame(3, $this->countRows('payment_allocations'));
        self::assertCount(2, $this->ledgerEntries());
    }

    public function testAmountMismatchIsQuarantinedWithoutAnyCredit(): void
    {
        $token = $this->createPaymentUser('+242061130003');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $reference = $response['payment']['external_reference'];
        $fake->setSuccessful($reference, 999);

        $this->postWebhook(['referenceId' => $reference, 'status' => 'SUCCESSFUL']);
        self::assertResponseIsSuccessful();
        self::assertSame('anomaly', $this->jsonResponse()['outcome']);

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame('anomaly', $this->jsonResponse()['payment']['status']);

        $this->getJson('/api/cards/'.$cardId.'/installments', $token);
        foreach ($this->jsonResponse()['installments'] as $installment) {
            self::assertSame(0, $installment['amount_paid']);
        }

        $this->getJson('/api/cards/'.$cardId, $token);
        self::assertSame(0, $this->jsonResponse()['card']['total_paid_amount']);

        self::assertSame(0, $this->countRows('ledger_entries'));
        self::assertSame(0, $this->countRows('payment_allocations'));
        self::assertSame(1, $this->countRows('payment_anomalies'));

        $anomaly = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT reason_code, amount FROM payment_anomalies ORDER BY id DESC LIMIT 1',
        );
        self::assertSame('amount_mismatch', $anomaly['reason_code']);
        self::assertSame(999, (int) $anomaly['amount']);
    }

    public function testUnknownReferenceIsQuarantined(): void
    {
        $this->fakePaymentProvider();

        $this->postWebhook(['referenceId' => '11111111-2222-4333-8444-555555555555', 'status' => 'SUCCESSFUL']);
        self::assertResponseIsSuccessful();
        self::assertSame('anomaly', $this->jsonResponse()['outcome']);

        self::assertSame(1, $this->countRows('webhook_events'));
        self::assertSame(1, $this->countRows('payment_anomalies'));
        self::assertSame(0, $this->countRows('payments'));

        $anomaly = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT reason_code FROM payment_anomalies ORDER BY id DESC LIMIT 1',
        );
        self::assertSame('unknown_reference', $anomaly['reason_code']);
    }

    public function testWebhookWithoutReferenceIsRejected(): void
    {
        $this->fakePaymentProvider();

        $this->postWebhook(['status' => 'SUCCESSFUL']);
        self::assertResponseStatusCodeSame(400);

        self::assertSame(0, $this->countRows('webhook_events'));
    }

    public function testPendingProviderStatusLeavesThePaymentPending(): void
    {
        $token = $this->createPaymentUser('+242061130004');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $reference = $response['payment']['external_reference'];
        $fake->setPending($reference);

        $this->postWebhook(['referenceId' => $reference, 'status' => 'PENDING']);
        self::assertResponseIsSuccessful();
        self::assertSame('pending', $this->jsonResponse()['outcome']);

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame('pending', $this->jsonResponse()['payment']['status']);
        self::assertSame(0, $this->countRows('ledger_entries'));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postWebhook(array $payload): void
    {
        $this->client->request(
            'POST',
            '/api/webhooks/mtn',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            (string) json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<array{account: string, direction: string, amount: int}>
     */
    private function ledgerEntries(): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT a.code AS account, e.direction AS direction, e.amount AS amount
             FROM ledger_entries e
             JOIN ledger_accounts a ON a.id = e.account_id
             ORDER BY e.id',
        );

        return array_map(static fn (array $row): array => [
            'account' => (string) $row['account'],
            'direction' => (string) $row['direction'],
            'amount' => (int) $row['amount'],
        ], $rows);
    }
}
