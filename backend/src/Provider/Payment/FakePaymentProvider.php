<?php

declare(strict_types=1);

namespace App\Provider\Payment;

use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\Dto\CollectionRequestResult;
use App\Provider\Payment\Dto\CollectionStatusResult;

/**
 * Fournisseur simulé pour le développement et les tests.
 * Interdit en production (ConfiguredPaymentProvider le refuse).
 */
final class FakePaymentProvider implements PaymentProviderInterface
{
    /** @var list<CollectionRequest> */
    private array $requests = [];

    /** @var array<string, CollectionStatusResult> */
    private array $statuses = [];

    private ?string $rejectionError = null;
    private bool $throwOnRequest = false;
    private bool $throwOnStatus = false;

    public function requestCollection(CollectionRequest $request): CollectionRequestResult
    {
        if ($this->throwOnRequest) {
            $this->throwOnRequest = false;
            throw new PaymentProviderException('Panne réseau simulée vers le fournisseur.');
        }

        if (null !== $this->rejectionError) {
            $error = $this->rejectionError;
            $this->rejectionError = null;

            return CollectionRequestResult::rejected(['message' => $error], $error);
        }

        $this->requests[] = $request;
        if (!isset($this->statuses[$request->externalReference])) {
            $this->statuses[$request->externalReference] = CollectionStatusResult::pending($request->externalReference);
        }

        return CollectionRequestResult::accepted(['referenceId' => $request->externalReference]);
    }

    public function getCollectionStatus(string $externalReference): CollectionStatusResult
    {
        if ($this->throwOnStatus) {
            $this->throwOnStatus = false;
            throw new PaymentProviderException('Panne réseau simulée lors de la lecture du statut.');
        }

        return $this->statuses[$externalReference] ?? CollectionStatusResult::notFound($externalReference);
    }

    public function setSuccessful(
        string $externalReference,
        int $amount,
        string $currency = 'XAF',
        ?string $financialTransactionId = null,
    ): static {
        $this->statuses[$externalReference] = new CollectionStatusResult(
            referenceId: $externalReference,
            status: ProviderStatus::SUCCESSFUL,
            providerStatus: 'SUCCESSFUL',
            financialTransactionId: $financialTransactionId ?? 'txn-'.$externalReference,
            amount: $amount,
            currency: strtoupper($currency),
            externalId: $externalReference,
            reason: null,
            rawPayload: [
                'referenceId' => $externalReference,
                'status' => 'SUCCESSFUL',
                'financialTransactionId' => $financialTransactionId ?? 'txn-'.$externalReference,
                'amount' => (string) $amount,
                'currency' => strtoupper($currency),
                'externalId' => $externalReference,
            ],
        );

        return $this;
    }

    public function setFailed(string $externalReference, string $reason = 'Request failed'): static
    {
        $this->statuses[$externalReference] = new CollectionStatusResult(
            referenceId: $externalReference,
            status: ProviderStatus::FAILED,
            providerStatus: 'FAILED',
            financialTransactionId: null,
            amount: null,
            currency: null,
            externalId: $externalReference,
            reason: $reason,
            rawPayload: [
                'referenceId' => $externalReference,
                'status' => 'FAILED',
                'reason' => $reason,
            ],
        );

        return $this;
    }

    public function setTimeout(string $externalReference): static
    {
        $this->statuses[$externalReference] = new CollectionStatusResult(
            referenceId: $externalReference,
            status: ProviderStatus::TIMEOUT,
            providerStatus: 'TIMEOUT',
            financialTransactionId: null,
            amount: null,
            currency: null,
            externalId: $externalReference,
            reason: 'Transaction timed out.',
            rawPayload: [
                'referenceId' => $externalReference,
                'status' => 'TIMEOUT',
            ],
        );

        return $this;
    }

    public function setPending(string $externalReference): static
    {
        $this->statuses[$externalReference] = CollectionStatusResult::pending($externalReference);

        return $this;
    }

    public function clearStatus(string $externalReference): static
    {
        unset($this->statuses[$externalReference]);

        return $this;
    }

    public function rejectNextRequest(string $error): static
    {
        $this->rejectionError = $error;

        return $this;
    }

    public function throwOnNextRequest(): static
    {
        $this->throwOnRequest = true;

        return $this;
    }

    public function throwOnNextStatus(): static
    {
        $this->throwOnStatus = true;

        return $this;
    }

    /**
     * @return list<CollectionRequest>
     */
    public function getRequests(): array
    {
        return $this->requests;
    }

    public function getLastRequest(): ?CollectionRequest
    {
        return [] === $this->requests ? null : $this->requests[array_key_last($this->requests)];
    }

    public function reset(): static
    {
        $this->requests = [];
        $this->statuses = [];
        $this->rejectionError = null;
        $this->throwOnRequest = false;
        $this->throwOnStatus = false;

        return $this;
    }
}
