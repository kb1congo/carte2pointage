<?php

declare(strict_types=1);

namespace App\Service\Payment;

/**
 * Génération des références uniques (UUID v4) envoyées à MTN en
 * X-Reference-Id et utilisées comme référence externe d'intention.
 */
final class PaymentReferenceGenerator
{
    public function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
