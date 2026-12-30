<?php

declare(strict_types=1);

namespace App\Provider\Payment;

/**
 * Erreur technique du fournisseur de paiement (réseau, HTTP 5xx, config).
 * Elle ne conclut jamais à un échec définitif : le paiement reste en attente
 * et sera réconcilié.
 */
final class PaymentProviderException extends \RuntimeException
{
}
