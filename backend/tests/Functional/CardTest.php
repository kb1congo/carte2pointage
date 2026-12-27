<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Domain\Card\CardDate;
use App\Entity\Card;
use App\Entity\CardSettings;
use App\Service\Terms\TermsService;
use App\Tests\Support\ApiTestCase;

final class CardTest extends ApiTestCase
{
    private TermsService $termsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->termsService = static::getContainer()->get(TermsService::class);
        $this->termsService->publish('v1', "Conditions générales d’utilisation de test.\nVersion v1.");
    }

    public function testTermsCurrentIsPublicAndConsistent(): void
    {
        $this->getJson('/api/terms/current');
        self::assertResponseIsSuccessful();
        $data = $this->jsonResponse();

        self::assertSame('v1', $data['version']);
        self::assertSame("Conditions générales d’utilisation de test.\nVersion v1.", $data['content']);
        self::assertSame(hash('sha256', $data['content']), $data['content_hash']);
        self::assertNotEmpty($data['effective_at']);
    }

    public function testQuoteForWeekAtMinimumAndBelowMinimum(): void
    {
        $token = $this->createUserAndLogin('+242061100001');

        $this->postJson('/api/cards/quote', [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 1000,
        ], $token);
        self::assertResponseIsSuccessful();
        $quote = $this->jsonResponse()['quote'];

        self::assertSame(1000, $quote['minimum_amount']);
        self::assertSame(7, $quote['installment_count']);
        self::assertSame(143, $quote['installment_amount']);
        self::assertSame(1001, $quote['base_target_amount']);
        self::assertSame(1001, $quote['target_amount']);
        self::assertSame(1, $quote['difference']);
        self::assertCount(7, $quote['due_dates']);
        self::assertSame(CardDate::format(CardDate::today()), $quote['start_date']);
        self::assertSame(
            CardDate::format(CardDate::addDays(CardDate::today(), 7)),
            $quote['end_date'],
        );
        self::assertStringContainsString('7 échéances de 143 XAF', $quote['rounding_explanation']);

        $this->postJson('/api/cards/quote', [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 999,
        ], $token);
        self::assertResponseStatusCodeSame(422);
        $error = $this->jsonResponse();
        self::assertSame('BELOW_MINIMUM', $error['code']);
        self::assertSame(1000, $error['details']['minimum_amount']);
        self::assertSame(1001, $error['details']['minimum_offer']['target_amount']);
        self::assertSame(143, $error['details']['minimum_offer']['installment_amount']);
    }

    public function testQuoteForMonthAppliesLongMinimumAndAllowedFrequencies(): void
    {
        $token = $this->createUserAndLogin('+242061100002');

        $this->postJson('/api/cards/quote', [
            'duration' => '1_month',
            'frequency' => 'daily',
            'requested_target_amount' => 5000,
        ], $token);
        self::assertResponseIsSuccessful();
        $quote = $this->jsonResponse()['quote'];
        self::assertSame(5000, $quote['minimum_amount']);
        self::assertSame(count($quote['due_dates']), $quote['installment_count']);
        $expectedInstallment = intdiv(5000 - 1, $quote['installment_count']) + 1;
        self::assertSame($expectedInstallment, $quote['installment_amount']);
        self::assertSame($expectedInstallment * $quote['installment_count'], $quote['target_amount']);

        $this->postJson('/api/cards/quote', [
            'duration' => '1_month',
            'frequency' => 'daily',
            'requested_target_amount' => 4999,
        ], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('BELOW_MINIMUM', $this->jsonResponse()['code']);
        self::assertSame(5000, $this->jsonResponse()['details']['minimum_amount']);

        $this->postJson('/api/cards/quote', [
            'duration' => '1_month',
            'frequency' => 'monthly',
            'requested_target_amount' => 5000,
        ], $token);
        self::assertResponseStatusCodeSame(422);

        $this->postJson('/api/cards/quote', [
            'duration' => '1_week',
            'frequency' => 'weekly',
            'requested_target_amount' => 1000,
        ], $token);
        self::assertResponseStatusCodeSame(422);
    }

    public function testCardCreationRequiresAcceptanceAndRevalidatesQuote(): void
    {
        $token = $this->createUserAndLogin('+242061100003');
        $basePayload = [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 1000,
            'terms_version' => 'v1',
            'accept_terms' => true,
            'accept_adjusted_target' => true,
            'accepted_target_amount' => 1001,
        ];

        $this->postJson('/api/cards', [], null);
        self::assertResponseStatusCodeSame(401);

        $this->postJson('/api/cards', $basePayload, $token);
        self::assertResponseStatusCodeSame(201);
        $cardPayload = $this->jsonResponse()['card'];
        self::assertSame(1000, $cardPayload['requested_target_amount']);
        self::assertSame(7, $cardPayload['installment_count']);
        self::assertSame(143, $cardPayload['installment_amount']);
        self::assertSame(1001, $cardPayload['base_target_amount']);
        self::assertSame(1001, $cardPayload['target_amount']);
        self::assertSame(1001, $cardPayload['accepted_target_amount']);
        self::assertSame(0, $cardPayload['carried_amount']);
        self::assertSame(0, $cardPayload['credit_balance']);
        self::assertSame('active', $cardPayload['status']);
        self::assertSame('v1', $cardPayload['terms_version']);
        self::assertSame(0, $cardPayload['total_paid_amount']);
        self::assertSame(1001, $cardPayload['remaining_to_save_amount']);
        $cardId = $cardPayload['id'];

        $this->getJson('/api/cards/'.$cardId.'/installments', $token);
        self::assertResponseIsSuccessful();
        $installments = $this->jsonResponse()['installments'];
        self::assertCount(7, $installments);
        self::assertSame(1, $installments[0]['position']);
        self::assertSame(143, $installments[0]['amount_due']);
        self::assertSame(0, $installments[0]['amount_paid']);
        self::assertSame('pending', $installments[0]['status']);
        self::assertSame(
            CardDate::format(CardDate::addDays(CardDate::today(), 1)),
            $installments[0]['due_date'],
        );
        self::assertSame(
            CardDate::format(CardDate::addDays(CardDate::today(), 7)),
            $installments[6]['due_date'],
        );

        $this->getJson('/api/cards', $token);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->jsonResponse()['cards']);

        $this->getJson('/api/cards/'.$cardId, $token);
        self::assertResponseIsSuccessful();
        self::assertSame($cardId, $this->jsonResponse()['card']['id']);

        // Nouvelle tentative : acceptations manquantes ou offre modifiée.
        $invalidCases = [
            [['accept_terms' => false], 'TERMS_NOT_ACCEPTED'],
            [['accept_adjusted_target' => false], 'TARGET_NOT_ACCEPTED'],
            [['accepted_target_amount' => 1000], 'TARGET_CHANGED'],
            [['terms_version' => 'v0'], 'TERMS_VERSION_CHANGED'],
        ];
        foreach ($invalidCases as [$override, $expectedCode]) {
            $payload = array_merge($basePayload, $override);
            $this->postJson('/api/cards', $payload, $token);
            $error = $this->jsonResponse();
            self::assertContains($this->client->getResponse()->getStatusCode(), [409, 422], (string) json_encode($error));
            self::assertSame($expectedCode, $error['code']);
        }
    }

    public function testCardLimitCountsOnlyOpenIncompleteCards(): void
    {
        $token = $this->createUserAndLogin('+242061100004');
        $settings = $this->entityManager->find(CardSettings::class, CardSettings::SINGLETON_ID);
        self::assertInstanceOf(CardSettings::class, $settings);
        $settings->setMaxOpenIncompleteCards(2);
        $this->entityManager->flush();

        $payload = [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 1000,
            'terms_version' => 'v1',
            'accept_terms' => true,
            'accept_adjusted_target' => true,
            'accepted_target_amount' => 1001,
        ];

        $this->postJson('/api/cards', $payload, $token);
        self::assertResponseStatusCodeSame(201);
        $firstId = $this->jsonResponse()['card']['id'];

        $this->postJson('/api/cards', $payload, $token);
        self::assertResponseStatusCodeSame(201);

        $this->postJson('/api/cards', $payload, $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('CARD_LIMIT_REACHED', $this->jsonResponse()['code']);

        $first = $this->entityManager->find(Card::class, $firstId);
        self::assertInstanceOf(Card::class, $first);
        $first->setStatus('complete');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->postJson('/api/cards', $payload, $token);
        self::assertResponseStatusCodeSame(201);
    }

    public function testCardsAreNotAccessibleByAnotherUser(): void
    {
        $token = $this->createUserAndLogin('+242061100005');
        $otherToken = $this->createUserAndLogin('+242061100006');

        $this->postJson('/api/cards', [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 1000,
            'terms_version' => 'v1',
            'accept_terms' => true,
            'accept_adjusted_target' => true,
            'accepted_target_amount' => 1001,
        ], $token);
        self::assertResponseStatusCodeSame(201);
        $cardId = $this->jsonResponse()['card']['id'];

        $this->getJson('/api/cards/'.$cardId, $otherToken);
        self::assertResponseStatusCodeSame(404);
        $this->getJson('/api/cards/'.$cardId.'/installments', $otherToken);
        self::assertResponseStatusCodeSame(404);
        $this->getJson('/api/cards/'.$cardId.'/renewal-quote', $otherToken);
        self::assertResponseStatusCodeSame(404);

        $this->getJson('/api/cards', $otherToken);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->jsonResponse()['cards']);
    }

    public function testRenewalQuoteForCompleteCardAtEndDate(): void
    {
        $token = $this->createUserAndLogin('+242061100007');
        $this->postJson('/api/cards', [
            'duration' => '1_week',
            'frequency' => 'daily',
            'requested_target_amount' => 1000,
            'terms_version' => 'v1',
            'accept_terms' => true,
            'accept_adjusted_target' => true,
            'accepted_target_amount' => 1001,
        ], $token);
        self::assertResponseStatusCodeSame(201);
        $cardId = $this->jsonResponse()['card']['id'];

        $this->getJson('/api/cards/'.$cardId.'/renewal-quote', $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('RENEWAL_NOT_ELIGIBLE', $this->jsonResponse()['code']);

        $connection = $this->entityManager->getConnection();
        $yesterday = CardDate::format(CardDate::addDays(CardDate::today(), -1));
        $connection->executeStatement(
            "UPDATE cards SET end_date = ?, status = 'complete', credit_balance = 50 WHERE id = ?",
            [$yesterday, $cardId],
        );
        $connection->executeStatement(
            "UPDATE installments SET amount_paid = amount_due, status = 'paid' WHERE card_id = ?",
            [$cardId],
        );
        $this->entityManager->clear();

        $this->getJson('/api/cards/'.$cardId.'/renewal-quote', $token);
        self::assertResponseIsSuccessful();
        $quote = $this->jsonResponse()['renewal_quote'];

        self::assertTrue($quote['eligible']);
        self::assertSame(1001, $quote['old_card']['paid_amount']);
        self::assertSame(0, $quote['old_card']['carried_amount']);
        self::assertSame(50, $quote['old_card']['credit_balance']);
        self::assertSame(1001, $quote['basis_amount']);
        self::assertSame(300, $quote['fee_rate_basis_points']);
        self::assertSame('3 %', $quote['fee_rate_label']);
        self::assertSame(31, $quote['fee_amount']);
        self::assertSame(970, $quote['carried_new_amount']);
        self::assertSame(1001, $quote['base_target_amount']);
        self::assertSame(1001, $quote['remaining_to_save_amount']);
        self::assertSame(1971, $quote['target_amount']);
        self::assertSame(50, $quote['credit_transferred_amount']);
        self::assertSame(2021, $quote['total_value_at_term_amount']);
        self::assertSame(7, $quote['installment_count']);
        self::assertSame(143, $quote['installment_amount']);
        self::assertSame(CardDate::format(CardDate::today()), $quote['effective_date']);
    }

    private function createUserAndLogin(string $phone): string
    {
        $this->registerAndVerify($phone);

        return $this->login($phone);
    }
}
