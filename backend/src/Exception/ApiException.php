<?php

namespace App\Exception;

final class ApiException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly int $statusCode,
        string $message,
        public readonly array $details = [],
        public readonly ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }
}
