<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\PaymentScenario;

final class PaymentTest extends ApiTestCase
{
    use PaymentScenario;

    public function testPaymentCreationStaysPendingAndCreditsNothing(): void
    {
        $token = $this->createPaymentUser('+242061120001');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $payment = $response['payment'];

        self::assertSame('pending', $payment['status']);
        self::assertSame('submitted', $payment['intent_status']);
        self::assertSame(300, $payment['amount']);
        self::assertSame('XAF', $payment['currency']);
        self::assertSame('mtn', $payment['provider']);
        self::assertSame(0, $payment['allocated_amount']);
        self::assertSame(0, $payment['credit_amount']);
        self::assertSame([], $payment['allocations']);
        self::assertNotEmpty($payment['external_reference']);
        self::assertNull($payment['confirmed_at']);

        // Une réponse positive du fournisseur n'est jamais un encaissement.
        $request = $fake->getLastRequest();
        self::assertNotNull($request);
        self::assertSame(300, $request->amount);
        self::assertSame('XAF', $request->currency);
        // Le WAF sandbox MTN rejette le caractère « # » (constat 2027-01-01).
        self::assertSame('Versement carte '.$cardId, $request->payerMessage);
        self::assertStringNotContainsString('#', (string) $request->payerMessage);

        self::assertSame(0, $this->countRows('ledger_entries'));
        self::assertSame(0, $this->countRows('payment_allocations'));

        $this->getJson('/api/payments/'.$payment['id'], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('pending', $this->jsonResponse()['payment']['status']);
    }

    public function testPaymentBelowMinimumIsRefused(): void
    {
        $token = $this->createPaymentUser('+242061120002');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $this->initiatePayment($token, $cardId, 100);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('PAYMENT_BELOW_MINIMUM', $this->jsonResponse()['code']);
        self::assertSame(143, $this->jsonResponse()['details']['minimum_payment_amount']);
        self::assertSame(0, $this->countRows('payment_intents'));
    }

    public function testPaymentAmountMustBeStrictlyPositive(): void
    {
        $token = $this->createPaymentUser('+242061120003');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $this->initiatePayment($token, $cardId, 0);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('PAYMENT_AMOUNT_INVALID', $this->jsonResponse()['code']);
    }

    public function testCompletedCardRefusesNewPayment(): void
    {
        $token = $this->createPaymentUser('+242061120004');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $this->entityManager->getConnection()->executeStatement(
            "UPDATE cards SET status = 'complete' WHERE id = ?",
            [$cardId],
        );
        $this->entityManager->clear();

        $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('CARD_NOT_PAYABLE', $this->jsonResponse()['code']);
    }

    public function testPaymentIsInvisibleToOtherUsers(): void
    {
        $token = $this->createPaymentUser('+242061120005');
        $otherToken = $this->createPaymentUser('+242061120006');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];

        $this->getJson('/api/payments/'.$paymentId, $otherToken);
        self::assertResponseStatusCodeSame(404);

        $this->initiatePayment($otherToken, $cardId, 300);
        self::assertResponseStatusCodeSame(404);
    }

    public function testIdempotencyKeyReplaysTheSamePayment(): void
    {
        $token = $this->createPaymentUser('+242061120007');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $first = $this->initiatePayment($token, $cardId, 300, 'key-1');
        self::assertResponseStatusCodeSame(201);
        $second = $this->initiatePayment($token, $cardId, 300, 'key-1');
        self::assertResponseStatusCodeSame(201);

        self::assertSame($first['payment']['id'], $second['payment']['id']);
        self::assertSame(1, $this->countRows('payment_intents'));
        self::assertSame(1, $this->countRows('payments'));

        $this->initiatePayment($token, $cardId, 500, 'key-1');
        self::assertResponseStatusCodeSame(409);
        self::assertSame('IDEMPOTENCY_KEY_CONFLICT', $this->jsonResponse()['code']);
    }

    public function testProviderRejectionMarksThePaymentAsFailed(): void
    {
        $token = $this->createPaymentUser('+242061120008');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();
        $fake->rejectNextRequest('Solde insuffisant.');

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(502);
        self::assertSame('PAYMENT_PROVIDER_REJECTED', $this->jsonResponse()['code']);
        $paymentId = $this->jsonResponse()['details']['payment_id'];

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertResponseIsSuccessful();
        self::assertSame('failed', $this->jsonResponse()['payment']['status']);
        self::assertSame('failed', $this->jsonResponse()['payment']['intent_status']);
        self::assertSame(0, $this->countRows('ledger_entries'));
    }

    public function testAmbiguousProviderErrorKeepsThePaymentPending(): void
    {
        $token = $this->createPaymentUser('+242061120009');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();
        $fake->throwOnNextRequest();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('pending', $response['payment']['status']);
        self::assertSame('pending', $response['payment']['intent_status']);
        self::assertNotNull($response['payment']['last_error']);

        // Le paiement reste réconciliable : la prochaine lecture tranchera.
        $this->getJson('/api/payments/'.$response['payment']['id'], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('pending', $this->jsonResponse()['payment']['status']);
    }

    public function testUnauthenticatedPaymentIsRefused(): void
    {
        $token = $this->createPaymentUser('+242061120010');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $this->postJson('/api/cards/'.$cardId.'/payments', ['amount' => 300]);
        self::assertResponseStatusCodeSame(401);
    }
}
