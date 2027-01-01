<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider\Payment;

use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\Dto\CollectionStatusResult;
use App\Provider\Payment\MtnMomoProvider;
use App\Provider\Payment\PaymentProviderException;
use App\Provider\Payment\ProviderStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MtnMomoProviderTest extends TestCase
{
    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
    }

    public function testRequestCollectionSubmitsAndNeverClaimsPayment(): void
    {
        $urls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $method.' '.$url;

            if (str_contains($url, '/collection/token/')) {
                return new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]);
            }

            self::assertSame('POST', $method);

            return new MockResponse('', ['http_code' => 202]);
        });

        $provider = $this->provider($client);
        $result = $provider->requestCollection($this->request('ref-1', 300));

        self::assertTrue($result->accepted);
        self::assertCount(2, $urls);
        self::assertStringContainsString('/collection/token/', $urls[0]);
        self::assertStringContainsString('/collection/v1_0/requesttopay', $urls[1]);
    }

    public function testTokenIsCachedBetweenCalls(): void
    {
        $tokenCalls = 0;
        $client = new MockHttpClient(function (string $method, string $url) use (&$tokenCalls): MockResponse {
            if (str_contains($url, '/collection/token/')) {
                ++$tokenCalls;

                return new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]);
            }

            return new MockResponse('', ['http_code' => 202]);
        });

        $provider = $this->provider($client);
        $provider->requestCollection($this->request('ref-1', 300));
        $provider->requestCollection($this->request('ref-2', 300));

        self::assertSame(1, $tokenCalls);
    }

    public function testUnauthorizedResponseRetriesOnceWithAFreshToken(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function (string $method, string $url) use (&$calls): MockResponse {
            ++$calls;

            if (str_contains($url, '/collection/token/')) {
                return new MockResponse('{"access_token":"token-'.$calls.'","expires_in":3600}', ['http_code' => 200]);
            }

            // Premier appel à l'API : jeton refusé, second : accepté.
            return new MockResponse('', ['http_code' => 2 === $calls ? 401 : 202]);
        });

        $provider = $this->provider($client);
        $result = $provider->requestCollection($this->request('ref-1', 300));

        self::assertTrue($result->accepted);
        self::assertSame(4, $calls);
    }

    public function testProviderRejectionIsReportedWithoutThrowing(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse('{"message":"Invalid parameter"}', ['http_code' => 400]),
        ]);

        $provider = $this->provider($client);
        $result = $provider->requestCollection($this->request('ref-1', 300));

        self::assertFalse($result->accepted);
        self::assertSame('Invalid parameter', $result->error);
    }

    public function testServerErrorRaisesATechnicalException(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse('boom', ['http_code' => 503]),
        ]);

        $provider = $this->provider($client);

        $this->expectException(PaymentProviderException::class);
        $provider->requestCollection($this->request('ref-1', 300));
    }

    public function testCollectionStatusIsParsedWithoutFloats(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse(
                '{"referenceId":"ref-1","status":"SUCCESSFUL","financialTransactionId":"txn-9","amount":"300.00","currency":"XAF"}',
                ['http_code' => 200],
            ),
        ]);

        $provider = $this->provider($client);
        $status = $provider->getCollectionStatus('ref-1');

        self::assertSame(ProviderStatus::SUCCESSFUL, $status->status);
        self::assertSame('SUCCESSFUL', $status->providerStatus);
        self::assertSame('txn-9', $status->financialTransactionId);
        self::assertSame(300, $status->amount);
        self::assertSame('XAF', $status->currency);
    }

    public function testUnknownReferenceIsReportedAsNotFound(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse('{"error":"Not found"}', ['http_code' => 404]),
        ]);

        $provider = $this->provider($client);
        $status = $provider->getCollectionStatus('ref-404');

        self::assertSame(ProviderStatus::NOT_FOUND, $status->status);
        self::assertSame('ref-404', $status->referenceId);
    }

    public function testTokenRequestCarriesNoBodyNorContentType(): void
    {
        $tokenOptions = null;
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$tokenOptions): MockResponse {
            if (str_contains($url, '/collection/token/')) {
                $tokenOptions = $options;

                return new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]);
            }

            return new MockResponse('', ['http_code' => 202]);
        });

        $this->provider($client)->requestCollection($this->request('ref-1', 300));

        self::assertIsArray($tokenOptions);
        // Doc MTN : aucune représentation de corps sur /token/ (cause de 400).
        self::assertArrayNotHasKey('json', $tokenOptions);
        self::assertEmpty($tokenOptions['body'] ?? null);

        $headerNames = array_map(
            static fn (string $header): string => strtolower(trim(explode(':', $header, 2)[0])),
            $tokenOptions['headers'] ?? [],
        );
        self::assertNotContains('content-type', $headerNames);
        self::assertNotEmpty($headerNames);
    }

    public function testFailedStatusReasonObjectKeepsCodeAndMessage(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse(
                '{"referenceId":"ref-1","status":"FAILED","reason":{"code":"PAYER_NOT_FOUND","message":"Payee does not exist"}}',
                ['http_code' => 200],
            ),
        ]);

        $provider = $this->provider($client);
        $status = $provider->getCollectionStatus('ref-1');

        self::assertSame(ProviderStatus::FAILED, $status->status);
        self::assertSame('Payee does not exist', $status->reason);
        self::assertSame('PAYER_NOT_FOUND', $status->reasonCode);
        self::assertSame('PAYER_NOT_FOUND: Payee does not exist', $status->failureReason('refus'));
        self::assertSame('refus', CollectionStatusResult::pending('ref-1')->failureReason('refus'));
    }

    public function testDecimalJsonAmountIsAcceptedOnlyWhenIntegral(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse('{"referenceId":"ref-1","status":"SUCCESSFUL","amount":300.0,"currency":"XAF"}', ['http_code' => 200]),
            new MockResponse('{"referenceId":"ref-2","status":"SUCCESSFUL","amount":300.5,"currency":"XAF"}', ['http_code' => 200]),
        ]);

        $provider = $this->provider($client);

        self::assertSame(300, $provider->getCollectionStatus('ref-1')->amount);
        self::assertNull($provider->getCollectionStatus('ref-2')->amount);
    }

    public function testRejectionMessageIncludesTheOfficialErrorCode(): void
    {
        $client = new MockHttpClient([
            new MockResponse('{"access_token":"token-1","expires_in":3600}', ['http_code' => 200]),
            new MockResponse(
                '{"code":"INVALID_PARAMETER","message":"Invalid currency"}',
                ['http_code' => 400],
            ),
        ]);

        $provider = $this->provider($client);
        $result = $provider->requestCollection($this->request('ref-1', 300));

        self::assertFalse($result->accepted);
        self::assertSame('INVALID_PARAMETER: Invalid currency', $result->error);
    }

    public function testIncompleteConfigurationIsRefused(): void
    {
        $provider = new MtnMomoProvider(
            new MockHttpClient(),
            $this->cache,
            '',
            'sub-key',
            'api-user',
            'api-key',
            'sandbox',
            'https://example.test/webhooks/mtn',
        );

        $this->expectException(PaymentProviderException::class);
        $provider->requestCollection($this->request('ref-1', 300));
    }

    private function provider(MockHttpClient $client): MtnMomoProvider
    {
        return new MtnMomoProvider(
            $client,
            $this->cache,
            'https://sandbox.example.test',
            'sub-key',
            'api-user',
            'api-key',
            'sandbox',
            'https://example.test/webhooks/mtn',
        );
    }

    private function request(string $reference, int $amount): CollectionRequest
    {
        return new CollectionRequest(
            externalReference: $reference,
            amount: $amount,
            currency: 'XAF',
            payerMsisdn: '242061234567',
            payerMessage: 'Versement carte #1',
            callbackUrl: 'https://example.test/webhooks/mtn',
        );
    }
}
