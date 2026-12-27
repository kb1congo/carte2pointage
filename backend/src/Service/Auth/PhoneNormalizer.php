<?php

namespace App\Service\Auth;

use App\Exception\ApiException;

final class PhoneNormalizer
{
    public function normalize(string $phone): string
    {
        $normalized = preg_replace('/[\s.\-()]/', '', trim($phone)) ?? '';

        if (!preg_match('/^\+?[0-9]{8,15}$/', $normalized)) {
            throw new ApiException(422, 'Numéro de téléphone invalide.', ['phone' => 'Le numéro doit contenir entre 8 et 15 chiffres, avec un + facultatif.']);
        }

        return $normalized;
    }
}
