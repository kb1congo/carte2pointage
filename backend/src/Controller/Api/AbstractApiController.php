<?php

namespace App\Controller\Api;

use App\Exception\ApiException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

abstract class AbstractApiController extends AbstractController
{
    /**
     * @return array<string, mixed>
     */
    protected function decodeJson(Request $request): array
    {
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException(400, 'Corps JSON invalide.');
        }

        if (!is_array($data)) {
            throw new ApiException(400, 'Corps JSON invalide.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function stringField(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function requireIntField(array $data, string $field): int
    {
        $value = $data[$field] ?? null;
        if (!is_int($value)) {
            throw new ApiException(422, sprintf('Le champ %s doit être un entier.', $field), [$field => 'Entier attendu.']);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function optionalIntField(array $data, string $field): ?int
    {
        if (!array_key_exists($field, $data) || null === $data[$field]) {
            return null;
        }

        return $this->requireIntField($data, $field);
    }

    protected function validate(object $dto, ValidatorInterface $validator): void
    {
        $violations = $validator->validate($dto);
        if (0 === count($violations)) {
            return;
        }

        throw new ApiException(422, 'Données invalides.', $this->formatViolations($violations));
    }

    /**
     * @return array<string, string>
     */
    private function formatViolations(ConstraintViolationListInterface $violations): array
    {
        $errors = [];
        foreach ($violations as $violation) {
            $property = $violation->getPropertyPath() ?: 'general';
            $errors[$property] = $violation->getMessage();
        }

        return $errors;
    }
}
