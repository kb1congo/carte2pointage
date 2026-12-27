<?php

namespace App\Tests\Support;

use App\Entity\CardSettings;
use App\Provider\Sms\SmsSenderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;
    protected RecordingSmsSender $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // Réinitialiser le schéma entier évite tout ordre de suppression instable
        // lorsque les tables métier ajoutent des clés étrangères entre elles.
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('DROP SCHEMA IF EXISTS public CASCADE');
        $connection->executeStatement('CREATE SCHEMA public');

        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->createSchema($metadata);

        $settings = new CardSettings();
        $this->entityManager->persist($settings);
        $this->entityManager->flush();

        $sms = static::getContainer()->get(SmsSenderInterface::class);
        if (!$sms instanceof RecordingSmsSender) {
            throw new \RuntimeException('Le service SMS de test doit être un RecordingSmsSender.');
        }
        $this->sms = $sms;
        $this->sms->reset();

        $limiterCache = static::getContainer()->get('rate_limiter_test');
        if ($limiterCache instanceof CacheItemPoolInterface) {
            $limiterCache->clear();
        }
    }

    protected function postJson(string $uri, array $payload, ?string $token = null): void
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request('POST', $uri, [], [], $headers, (string) json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function getJson(string $uri, ?string $token = null): void
    {
        $headers = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request('GET', $uri, [], [], $headers);
    }

    protected function register(string $phone, string $password = 'MotDePasse123!'): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Client Test',
            'phone' => $phone,
            'password' => $password,
        ]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
    }

    protected function verifyOtp(string $phone): void
    {
        $code = $this->sms->lastCodeFor($phone);
        self::assertNotNull($code, 'Aucun code OTP enregistré pour ce téléphone.');

        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'code' => $code,
        ]);
        self::assertResponseStatusCodeSame(200, (string) $this->client->getResponse()->getContent());
    }

    protected function registerAndVerify(string $phone, string $password = 'MotDePasse123!'): void
    {
        $this->register($phone, $password);
        $this->verifyOtp($phone);
    }

    protected function login(string $phone, string $password = 'MotDePasse123!'): string
    {
        $this->postJson('/api/auth/login', ['phone' => $phone, 'password' => $password]);
        self::assertResponseStatusCodeSame(200, (string) $this->client->getResponse()->getContent());

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $data['token'];
    }

    protected function jsonResponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
