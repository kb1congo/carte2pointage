<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Provider\Payment\FakePaymentProvider;
use App\Service\Terms\TermsService;

/**
 * Scénarios partagés des tests de paiement (phase 3) : utilisateur,
 * carte active et fournisseur simulé réinitialisé.
 */
trait PaymentScenario
{
    protected function createPaymentUser(string $phone): string
    {
        $this->registerAndVerify($phone);

        return $this->login($phone);
    }

    /**
     * Crée une carte active de 1 000 XAF demandés (7 échéances de 143 XAF,
     * minimum de paiement 143 XAF) et renvoie son identifiant.
     */
    protected function createActiveCard(string $token, int $requestedTargetAmount = 1000): int
    {
        $terms = static::getContainer()->get(TermsService::class);
        if (!$terms instanceof TermsService) {
            throw new \RuntimeException('Service de CGU introuvable.');
        }
        if (null === $terms->current()) {
            $terms->publish('v1', "Conditions générales d’utilisation de test.\nVersion v1.");
        }

        $this->postJson('/api/cards', [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => $requestedTargetAmount,
            'terms_version' => 'v1',
            'accept_terms' => true,
            'accept_adjusted_target' => true,
            'accepted_target_amount' => 1001,
        ], $token);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return (int) $this->jsonResponse()['card']['id'];
    }

    protected function fakePaymentProvider(): FakePaymentProvider
    {
        $provider = static::getContainer()->get(FakePaymentProvider::class);
        if (!$provider instanceof FakePaymentProvider) {
            throw new \RuntimeException('Le fournisseur de paiement de test doit être un FakePaymentProvider.');
        }
        $provider->reset();

        return $provider;
    }

    /**
     * @return array<string, mixed>
     */
    protected function initiatePayment(string $token, int $cardId, int $amount, ?string $idempotencyKey = null): array
    {
        $headers = [];
        if (null !== $idempotencyKey) {
            $headers['HTTP_IDEMPOTENCY_KEY'] = $idempotencyKey;
        }

        $this->client->request(
            'POST',
            '/api/cards/'.$cardId.'/payments',
            [],
            [],
            array_merge(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], $headers),
            (string) json_encode(['amount' => $amount], JSON_THROW_ON_ERROR),
        );

        return $this->jsonResponse();
    }

    protected function countRows(string $table): int
    {
        return (int) $this->entityManager->getConnection()
            ->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));
    }
}
