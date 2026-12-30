<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\PaymentScenario;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

final class PaymentReconciliationTest extends ApiTestCase
{
    use PaymentScenario;

    public function testReconciliationConfirmsAPaymentWithoutWebhook(): void
    {
        $token = $this->createPaymentUser('+242061140001');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $reference = $response['payment']['external_reference'];
        $fake->setSuccessful($reference, 300);
        $this->ageSubmittedIntents();

        self::assertSame(0, $this->countRows('ledger_entries'));

        $tester = $this->runCommand('app:payments:reconcile');
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 confirmé(s)', $tester->getDisplay());

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame('confirmed', $this->jsonResponse()['payment']['status']);
        self::assertSame(300, $this->jsonResponse()['payment']['allocated_amount']);
        self::assertSame(2, $this->ledgerRowCounts());

        $this->getJson('/api/cards/'.$cardId.'/installments', $token);
        self::assertSame(143, $this->jsonResponse()['installments'][0]['amount_paid']);
    }

    public function testReconciliationIsIdempotent(): void
    {
        $token = $this->createPaymentUser('+242061140002');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $fake->setSuccessful($response['payment']['external_reference'], 300);
        $this->ageSubmittedIntents();

        $first = $this->runCommand('app:payments:reconcile');
        $first->assertCommandIsSuccessful();
        self::assertStringContainsString('1 confirmé(s)', $first->getDisplay());

        $second = $this->runCommand('app:payments:reconcile');
        $second->assertCommandIsSuccessful();
        self::assertStringContainsString('0 confirmé(s)', $second->getDisplay());

        self::assertSame(2, $this->ledgerRowCounts());
        self::assertSame(3, $this->countRows('payment_allocations'));
    }

    public function testReconciliationExpiresAnIntentionLeftPending(): void
    {
        $token = $this->createPaymentUser('+242061140003');
        $cardId = $this->createActiveCard($token);
        $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];

        $this->entityManager->getConnection()->executeStatement(
            "UPDATE payment_intents SET expires_at = NOW() - INTERVAL '1 minute'",
        );

        $tester = $this->runCommand('app:payments:reconcile');
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 expiré(s)', $tester->getDisplay());

        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame('expired', $this->jsonResponse()['payment']['status']);
        self::assertSame('expired', $this->jsonResponse()['payment']['intent_status']);
        self::assertSame(0, $this->countRows('ledger_entries'));
    }

    public function testReconciliationReportsProviderFailuresWithoutConclusion(): void
    {
        $token = $this->createPaymentUser('+242061140004');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $paymentId = $response['payment']['id'];
        $fake->throwOnNextStatus();
        $this->ageSubmittedIntents();

        $tester = $this->runCommand('app:payments:reconcile');
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 erreur(s)', $tester->getDisplay());

        // Une erreur technique ne conclut jamais à un échec : le paiement
        // reste en attente et sera réconcilié plus tard.
        $this->getJson('/api/payments/'.$paymentId, $token);
        self::assertSame('pending', $this->jsonResponse()['payment']['status']);
    }

    public function testAccountingInvariantsHoldAfterConfirmation(): void
    {
        $token = $this->createPaymentUser('+242061140005');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $fake->setSuccessful($response['payment']['external_reference'], 300);
        $this->ageSubmittedIntents();

        $before = $this->runCommand('app:payments:check-invariants');
        $before->assertCommandIsSuccessful($before->getDisplay());

        $reconcile = $this->runCommand('app:payments:reconcile');
        $reconcile->assertCommandIsSuccessful();

        $after = $this->runCommand('app:payments:check-invariants');
        $after->assertCommandIsSuccessful();
    }

    public function testAccountingInvariantsDetectCorruptedData(): void
    {
        $token = $this->createPaymentUser('+242061140006');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $fake->setSuccessful($response['payment']['external_reference'], 300);
        $this->ageSubmittedIntents();
        $this->runCommand('app:payments:reconcile')->assertCommandIsSuccessful();

        // Corruption volontaire : montant du paiement modifié après coup.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE payments SET amount = amount + 1',
        );

        $tester = $this->runCommand('app:payments:check-invariants');
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('violation', $tester->getDisplay());
    }

    public function testLedgerEntriesAreImmutableAtDatabaseLevel(): void
    {
        $token = $this->createPaymentUser('+242061140007');
        $cardId = $this->createActiveCard($token);
        $fake = $this->fakePaymentProvider();

        $response = $this->initiatePayment($token, $cardId, 300);
        self::assertResponseStatusCodeSame(201);
        $fake->setSuccessful($response['payment']['external_reference'], 300);
        $this->ageSubmittedIntents();
        $this->runCommand('app:payments:reconcile')->assertCommandIsSuccessful();

        $connection = $this->entityManager->getConnection();
        $connection->executeStatement(<<<'SQL'
            CREATE FUNCTION forbid_ledger_entries_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Les écritures du grand livre sont immuables.';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        $connection->executeStatement(
            'CREATE TRIGGER trg_ledger_entries_immutable BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION forbid_ledger_entries_mutation()',
        );

        $this->expectException(\Doctrine\DBAL\Exception::class);
        $connection->executeStatement('UPDATE ledger_entries SET amount = 0');
    }

    private function runCommand(string $name): ApplicationTester
    {
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => $name]);

        return $tester;
    }

    private function ageSubmittedIntents(): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE payment_intents SET submitted_at = NOW() - INTERVAL '5 minutes'",
        );
    }

    private function ledgerRowCounts(): int
    {
        return $this->countRows('ledger_entries');
    }
}
