<?php

declare(strict_types=1);

namespace App\Provider\Payment;

use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\Dto\CollectionRequestResult;
use App\Provider\Payment\Dto\CollectionStatusResult;

/**
 * Abstraction des opérateurs de paiement (ARCHITECTURE §9).
 * Une réponse positive de requestCollection n'est jamais une preuve de
 * paiement : seul getCollectionStatus (revérifié) fait foi.
 */
interface PaymentProviderInterface
{
    public function requestCollection(CollectionRequest $request): CollectionRequestResult;

    public function getCollectionStatus(string $externalReference): CollectionStatusResult;
}
