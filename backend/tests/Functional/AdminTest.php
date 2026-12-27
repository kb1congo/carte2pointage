<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\ApiTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminTest extends ApiTestCase
{
    public function testAdminRequiresAuthenticationAndLoginWorksWithCsrf(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');

        $crawler = $this->client->request('GET', '/admin/login');
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('input[name="_csrf_token"]')->attr('value');
        self::assertNotEmpty($token);

        $user = (new User())
            ->setName('Admin Test')
            ->setPhone('+242069999999')
            ->setRoles(['ROLE_ADMIN'])
            ->setPhoneVerifiedAt(new \DateTimeImmutable())
            ->setStatus(User::STATUS_ACTIVE);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'AdminPassword123!'));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->client->request('POST', '/admin/login', [
            '_username' => '+242069999999',
            '_password' => 'AdminPassword123!',
            '_csrf_token' => $token,
        ]);

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Tableau de bord', (string) $this->client->getResponse()->getContent());
    }

    public function testAdminLoginFailsWithInvalidCsrf(): void
    {
        $this->client->request('POST', '/admin/login', [
            '_username' => '+242069999999',
            '_password' => 'AdminPassword123!',
            '_csrf_token' => 'invalide',
        ]);

        self::assertResponseRedirects('/admin/login');
    }
}
