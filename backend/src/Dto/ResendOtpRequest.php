<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ResendOtpRequest
{
    #[Assert\NotBlank(message: 'Le numéro de téléphone est obligatoire.')]
    public string $phone = '';
}
