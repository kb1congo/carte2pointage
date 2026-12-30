<?php

declare(strict_types=1);

namespace App\Provider\Payment;

use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\Dto\CollectionRequestResult;
use App\Provider\Payment\Dto\CollectionStatusResult;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Intégration MTN MoMo Collections (option A).
 *
 * Hypothèses à confronter à la documentation MTN (phase 3.0/3.7) :
 * URLs, en-têtes, format MSISDN, statuts et codes d'erreur. Une réponse
 * 202 à requestToPay n'est qu'une acceptation de la demande.
 */
final class MtnMomoProvider implements PaymentProviderInterface
{
    private const TOKEN_CACHE_KEY = 'mtn_momo_access_token';
    private const TOKEN_SAFETY_MARGIN = 60;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly string $apiUrl,
        private readonly string $subscriptionKey,
        private readonly string $apiUser,
        private readonly string $apiKey,
        private readonly string $targetEnvironment,
        private readonly string $callbackUrl,
    ) {
    }

    public function requestCollection(CollectionRequest $request): CollectionRequestResult
    {
        $this->requireConfiguration();

        $payload = [
            'amount' => (string) $request->amount,
            'currency' => $request->currency,
            'externalId' => $request->externalReference,
            'payer' => [
                'partyIdType' => 'MSISDN',
                'partyId' => $request->payerMsisdn,
            ],
            'payerMessage' => $request->payerMessage,
            'payeeNote' => $request->payerMessage,
        ];

        $headers = [
            'X-Reference-Id' => $request->externalReference,
            'X-Target-Environment' => $this->targetEnvironment,
            'Ocp-Apim-Subscription-Key' => $this->subscriptionKey,
        ];
        if ('' !== trim($this->callbackUrl)) {
            $headers['X-Callback-Url'] = $this->callbackUrl;
        }

        $response = $this->requestWithToken('POST', '/collection/v1_0/requesttopay', $headers, $payload);
        $statusCode = $response->getStatusCode();
        $body = $this->decodeBody($response->getContent(false));

        if (202 === $statusCode) {
            return CollectionRequestResult::accepted($body);
        }

        if ($statusCode >= 400 && $statusCode < 500) {
            return CollectionRequestResult::rejected(
                $body,
                (string) ($body['message'] ?? $body['reason'] ?? sprintf('Refus du fournisseur (HTTP %d).', $statusCode)),
            );
        }

        throw new PaymentProviderException(
            sprintf('La demande de paiement MTN a échoué (statut HTTP %d).', $statusCode),
        );
    }

    public function getCollectionStatus(string $externalReference): CollectionStatusResult
    {
        $this->requireConfiguration();

        $headers = [
            'X-Target-Environment' => $this->targetEnvironment,
            'Ocp-Apim-Subscription-Key' => $this->subscriptionKey,
        ];

        $response = $this->requestWithToken('GET', '/collection/v1_0/requesttopay/'.$externalReference, $headers);
        $statusCode = $response->getStatusCode();

        if (404 === $statusCode) {
            return CollectionStatusResult::notFound($externalReference);
        }

        if ($statusCode >= 400 && $statusCode < 500) {
            throw new PaymentProviderException(
                sprintf('Lecture du statut MTN refusée (HTTP %d).', $statusCode),
            );
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            throw new PaymentProviderException(
                sprintf('Lecture du statut MTN impossible (statut HTTP %d).', $statusCode),
            );
        }

        $body = $this->decodeBody($response->getContent(false));
        $body['referenceId'] = $body['referenceId'] ?? $externalReference;

        return CollectionStatusResult::fromProviderPayload($body);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $json
     *
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     */
    private function requestWithToken(string $method, string $path, array $headers, ?array $json = null): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $retryOnUnauthorized = true;

        while (true) {
            $response = $this->httpClient->request($method, rtrim($this->apiUrl, '/').$path, [
                'headers' => array_merge(
                    [
                        'Authorization' => 'Bearer '.$this->token(),
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ],
                    $headers,
                ),
                'json' => $json,
                'timeout' => 20,
            ]);

            if (401 !== $response->getStatusCode() || !$retryOnUnauthorized) {
                return $response;
            }

            // Jeton expiré ou refusé : on l'invalide et on retente une fois.
            $retryOnUnauthorized = false;
            $this->cache->deleteItem(self::TOKEN_CACHE_KEY);
        }
    }

    private function token(): string
    {
        $item = $this->cache->getItem(self::TOKEN_CACHE_KEY);
        $token = $item->isHit() ? (string) $item->get() : '';
        if ('' !== $token) {
            return $token;
        }

        $response = $this->httpClient->request('POST', rtrim($this->apiUrl, '/').'/collection/token/', [
            'auth_basic' => [$this->apiUser, $this->apiKey],
            'headers' => [
                'Ocp-Apim-Subscription-Key' => $this->subscriptionKey,
                'Content-Type' => 'application/json',
            ],
            'json' => [],
            'timeout' => 20,
        ]);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new PaymentProviderException(
                sprintf('Authentification MTN impossible (statut HTTP %d).', $response->getStatusCode()),
            );
        }

        $body = $this->decodeBody($response->getContent(false));
        $token = (string) ($body['access_token'] ?? '');
        if ('' === $token) {
            throw new PaymentProviderException('Réponse d’authentification MTN invalide (access_token manquant).');
        }

        $expiresIn = (int) ($body['expires_in'] ?? 300);
        $ttl = max(30, min($expiresIn, 3600) - self::TOKEN_SAFETY_MARGIN);
        $item->set($token);
        $item->expiresAfter($ttl);
        $this->cache->save($item);

        return $token;
    }

    private function requireConfiguration(): void
    {
        if ('' === trim($this->apiUrl)
            || '' === trim($this->subscriptionKey)
            || '' === trim($this->apiUser)
            || '' === trim($this->apiKey)
            || '' === trim($this->targetEnvironment)
        ) {
            throw new PaymentProviderException(
                'La configuration MTN MoMo est incomplète (MTN_MOMO_BASE_URL, MTN_MOMO_SUBSCRIPTION_KEY, MTN_MOMO_API_USER, MTN_MOMO_API_KEY, MTN_MOMO_TARGET_ENVIRONMENT).',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeBody(string $content): array
    {
        if ('' === trim($content)) {
            return [];
        }

        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['raw' => $content];
        }

        return is_array($decoded) ? $decoded : ['value' => $decoded];
    }
}
