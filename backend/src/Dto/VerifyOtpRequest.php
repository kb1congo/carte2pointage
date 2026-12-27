<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class VerifyOtpRequest
{
    #[Assert\NotBlank(message: 'Le numéro de téléphone est obligatoire.')]
    public string $phone = '';

    #[Assert\NotBlank(message: 'Le code est obligatoire.')]
    #[Assert\Regex(pattern: '/^\d{6}$/', message: 'Le code doit contenir 6 chiffres.')]
    public string $code = '';
}
