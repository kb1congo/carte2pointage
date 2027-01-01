<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider\Payment;

use App\Provider\Payment\ConfiguredPaymentProvider;
use App\Provider\Payment\FakePaymentProvider;
use App\Provider\Payment\MtnMomoProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Garde-fous de production du fournisseur de paiement (D-042, D-047) :
 * driver MTN, environnement MTN en production, cible pays (jamais
 * "sandbox") et devise XAF obligatoires.
 */
final class ConfiguredPaymentProviderTest extends TestCase
{
    public function testProductionRequiresTheMtnDriver(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('fake', 'prod', 'production', 'mtncongo', 'XAF');
    }

    public function testProductionRequiresTheProductionMtnEnvironment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('mtn', 'prod', 'sandbox', 'mtncongo', 'XAF');
    }

    public function testProductionRefusesTheSandboxTargetEnvironment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('mtn', 'prod', 'production', 'sandbox', 'XAF');
    }

    public function testProductionRefusesAnEmptyTargetEnvironment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('mtn', 'prod', 'production', '', 'XAF');
    }

    public function testProductionRefusesAnyCurrencyOtherThanXaf(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('mtn', 'prod', 'production', 'mtncongo', 'EUR');
    }

    public function testProductionAcceptsMtnWithCountryTargetAndXaf(): void
    {
        $provider = $this->provider('mtn', 'prod', 'production', 'mtncongo', 'XAF');

        self::assertSame(ConfiguredPaymentProvider::DRIVER_MTN, $provider->driver());
    }

    public function testDevelopmentKeepsTheFakeDriverAndSandboxTarget(): void
    {
        $provider = $this->provider('fake', 'dev', 'sandbox', 'sandbox', 'XAF');

        self::assertSame(ConfiguredPaymentProvider::DRIVER_FAKE, $provider->driver());
    }

    public function testSandboxTestingMayUseEurOutsideProduction(): void
    {
        // La sandbox MTN n'accepte que EUR (D-047) : admis hors production.
        $provider = $this->provider('mtn', 'dev', 'sandbox', 'sandbox', 'EUR');

        self::assertSame(ConfiguredPaymentProvider::DRIVER_MTN, $provider->driver());
    }

    public function testAnInvalidDriverIsRefusedInAnyEnvironment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provider('other', 'dev', 'sandbox', 'sandbox', 'XAF');
    }

    private function provider(
        string $driver,
        string $appEnv,
        string $mtnEnvironment,
        string $targetEnvironment,
        string $currency,
    ): ConfiguredPaymentProvider {
        $mtnProvider = new MtnMomoProvider(
            new MockHttpClient(),
            new ArrayAdapter(),
            'https://sandbox.example.test',
            'sub-key',
            'api-user',
            'api-key',
            $targetEnvironment,
            '',
        );

        return new ConfiguredPaymentProvider(
            new FakePaymentProvider(),
            $mtnProvider,
            $driver,
            $appEnv,
            $mtnEnvironment,
            $targetEnvironment,
            $currency,
        );
    }
}
