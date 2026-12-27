<?php

namespace App\Provider\Sms;

final class ConfiguredSmsSender implements SmsSenderInterface
{
    public function __construct(
        private readonly LogSmsSender $logSender,
        private readonly MtnSmsSender $mtnSender,
        private readonly string $driver,
        private readonly string $appEnv,
    ) {
        $driver = strtolower(trim($driver));
        if ('log' !== $driver && 'mtn' !== $driver) {
            throw new \InvalidArgumentException(sprintf('SMS_DRIVER invalide : "%s". Valeurs attendues : log, mtn.', $driver));
        }
        if ('prod' === $appEnv && 'mtn' !== $driver) {
            throw new \InvalidArgumentException('En production, SMS_DRIVER doit être configuré sur "mtn".');
        }
    }

    public function send(string $phone, string $message): void
    {
        match (strtolower(trim($this->driver))) {
            'log' => $this->logSender->send($phone, $message),
            'mtn' => $this->mtnSender->send($phone, $message),
            default => throw new \LogicException('Configuration SMS invalide.'),
        };
    }
}
