<?php

namespace App\Tests\Functional;

use App\Entity\AuditLog;
use App\Entity\CardSettings;
use App\Entity\TermsVersion;
use App\Entity\User;
use App\Service\Terms\TermsService;
use App\Tests\Support\ApiTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminCardTest extends ApiTestCase
{
    public function testCardSettingsCanBeEditedInAdminAndChangeIsAudited(): void
    {
        $this->createAdminAndLogin();

        $this->client->request('GET', '/admin/card-settings/1/edit');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Paramètres des cartes', (string) $this->client->getResponse()->getContent());

        $this->client->request(
            'POST',
            '/admin/card-settings/1/edit',
            [
                'CardSettings' => [
                    'minimumWeeklyAmount' => '1200',
                    'minimumLongAmount' => '6000',
                    'maxOpenIncompleteCards' => '5',
                    '_token' => 'csrf-token',
                ],
            ],
            [],
            ['HTTP_ORIGIN' => 'http://localhost'],
        );
        self::assertTrue($this->client->getResponse()->isRedirection(), (string) $this->client->getResponse()->getStatusCode());

        $this->entityManager->clear();
        $settings = $this->entityManager->find(CardSettings::class, CardSettings::SINGLETON_ID);
        self::assertInstanceOf(CardSettings::class, $settings);
        self::assertSame(1200, $settings->getMinimumWeeklyAmount());
        self::assertSame(6000, $settings->getMinimumLongAmount());
        self::assertSame(5, $settings->getMaxOpenIncompleteCards());

        $audit = $this->entityManager->getRepository(AuditLog::class)->findOneBy(
            ['action' => 'card_settings.updated'],
            ['id' => 'DESC'],
        );
        self::assertInstanceOf(AuditLog::class, $audit);
        self::assertSame(
            ['minimum_weekly_amount' => 1000, 'minimum_long_amount' => 5000, 'max_open_incomplete_cards' => 10],
            $audit->getBeforeData(),
        );
        self::assertSame(
            ['minimum_weekly_amount' => 1200, 'minimum_long_amount' => 6000, 'max_open_incomplete_cards' => 5],
            $audit->getAfterData(),
        );
    }

    public function testCardSettingsRejectsNonPositiveValues(): void
    {
        $this->createAdminAndLogin();

        $this->client->request(
            'POST',
            '/admin/card-settings/1/edit',
            [
                'CardSettings' => [
                    'minimumWeeklyAmount' => '-5',
                    'minimumLongAmount' => '5000',
                    'maxOpenIncompleteCards' => '10',
                    '_token' => 'csrf-token',
                ],
            ],
            [],
            ['HTTP_ORIGIN' => 'http://localhost'],
        );
        self::assertFalse($this->client->getResponse()->isRedirection());

        $this->entityManager->clear();
        $settings = $this->entityManager->find(CardSettings::class, CardSettings::SINGLETON_ID);
        self::assertInstanceOf(CardSettings::class, $settings);
        self::assertSame(1000, $settings->getMinimumWeeklyAmount());
    }

    public function testTermsVersionCanBePublishedInAdminButNotEdited(): void
    {
        $this->createAdminAndLogin();
        $termsService = static::getContainer()->get(TermsService::class);
        $termsService->publish('v1', "Version 1 des CGU de test.");

        $this->client->request('GET', '/admin/terms-version/new');
        self::assertResponseIsSuccessful();

        $this->client->request(
            'POST',
            '/admin/terms-version/new',
            [
                'TermsVersion' => [
                    'version' => 'v2',
                    'content' => "Version 2 des CGU de test.\nMise à jour.",
                    '_token' => 'csrf-token',
                ],
            ],
            [],
            ['HTTP_ORIGIN' => 'http://localhost'],
        );
        self::assertTrue($this->client->getResponse()->isRedirection(), (string) $this->client->getResponse()->getStatusCode());

        $this->entityManager->clear();
        $v2 = $this->entityManager->getRepository(TermsVersion::class)->findOneBy(['version' => 'v2']);
        self::assertInstanceOf(TermsVersion::class, $v2);
        self::assertSame(hash('sha256', "Version 2 des CGU de test.\nMise à jour."), $v2->getContentHash());
        self::assertSame('v2', $termsService->current()?->getVersion());

        $this->expectException(\LogicException::class);
        $v2->setContent('Modification interdite.');
    }

    private function createAdminAndLogin(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');
        $token = $crawler->filter('input[name="_csrf_token"]')->attr('value');

        $user = (new User())
            ->setName('Admin Test')
            ->setPhone('+242069999998')
            ->setRoles(['ROLE_ADMIN'])
            ->setPhoneVerifiedAt(new \DateTimeImmutable())
            ->setStatus(User::STATUS_ACTIVE);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'AdminPassword123!'));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->client->request('POST', '/admin/login', [
            '_username' => '+242069999998',
            '_password' => 'AdminPassword123!',
            '_csrf_token' => $token,
        ]);
        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }
}
