<?php

namespace App\Tests\Support;

use App\Provider\Sms\SmsSenderInterface;

final class RecordingSmsSender implements SmsSenderInterface
{
    /** @var list<array{phone: string, message: string}> */
    private array $messages = [];

    public function send(string $phone, string $message): void
    {
        $this->messages[] = ['phone' => $phone, 'message' => $message];
    }

    public function lastMessageFor(string $phone): ?string
    {
        for ($i = count($this->messages) - 1; $i >= 0; --$i) {
            if ($this->messages[$i]['phone'] === $phone) {
                return $this->messages[$i]['message'];
            }
        }

        return null;
    }

    public function lastCodeFor(string $phone): ?string
    {
        $message = $this->lastMessageFor($phone);
        if (null === $message || !preg_match('/\b(\d{6})\b/', $message, $matches)) {
            return null;
        }

        return $matches[1];
    }

    public function reset(): void
    {
        $this->messages = [];
    }
}
