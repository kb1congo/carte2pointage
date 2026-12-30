<?php

declare(strict_types=1);

namespace App\Provider\Payment;

use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\Dto\CollectionRequestResult;
use App\Provider\Payment\Dto\CollectionStatusResult;

/**
 * Sélection du fournisseur selon PAYMENT_DRIVER, avec garde-fous :
 * en production, seul le driver "mtn" et l'environnement "production"
 * sont admis (symétrie de SMS_DRIVER avec LogSmsSender, D-025).
 */
final class ConfiguredPaymentProvider implements PaymentProviderInterface
{
    public const DRIVER_FAKE = 'fake';
    public const DRIVER_MTN = 'mtn';

    public function __construct(
        private readonly FakePaymentProvider $fakeProvider,
        private readonly MtnMomoProvider $mtnProvider,
        private readonly string $driver,
        private readonly string $appEnv,
        private readonly string $mtnEnvironment,
    ) {
        $driver = strtolower(trim($driver));
        if (!in_array($driver, [self::DRIVER_FAKE, self::DRIVER_MTN], true)) {
            throw new \InvalidArgumentException(sprintf(
                'PAYMENT_DRIVER invalide : "%s". Valeurs attendues : fake, mtn.',
                $driver,
            ));
        }

        if ('prod' === $appEnv) {
            if (self::DRIVER_MTN !== $driver) {
                throw new \InvalidArgumentException('En production, PAYMENT_DRIVER doit être configuré sur "mtn".');
            }
            if ('production' !== strtolower(trim($mtnEnvironment))) {
                throw new \InvalidArgumentException('En production, MTN_MOMO_ENV doit être configuré sur "production".');
            }
        }
    }

    public function driver(): string
    {
        return strtolower(trim($this->driver));
    }

    public function requestCollection(CollectionRequest $request): CollectionRequestResult
    {
        return $this->delegate()->requestCollection($request);
    }

    public function getCollectionStatus(string $externalReference): CollectionStatusResult
    {
        return $this->delegate()->getCollectionStatus($externalReference);
    }

    private function delegate(): PaymentProviderInterface
    {
        return self::DRIVER_MTN === $this->driver() ? $this->mtnProvider : $this->fakeProvider;
    }
}
