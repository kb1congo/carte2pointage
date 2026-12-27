<?php

namespace App\Provider\Sms;

use Psr\Log\LoggerInterface;

final class LogSmsSender implements SmsSenderInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function send(string $phone, string $message): void
    {
        $this->logger->info(sprintf('SMS simulé pour %s : %s', $phone, $message), [
            'phone' => $phone,
            'message' => $message,
        ]);
    }
}
