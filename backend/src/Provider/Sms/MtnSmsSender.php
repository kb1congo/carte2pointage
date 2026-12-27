<?php

namespace App\Provider\Sms;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final class MtnSmsSender implements SmsSenderInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiUrl,
        private readonly string $apiKey,
        private readonly string $senderId,
    ) {
    }

    public function send(string $phone, string $message): void
    {
        if ('' === trim($this->apiUrl) || '' === trim($this->apiKey) || '' === trim($this->senderId)) {
            throw new \RuntimeException('La configuration SMS MTN est incomplète (MTN_SMS_API_URL, MTN_SMS_API_KEY, MTN_SMS_SENDER_ID).');
        }

        $response = $this->httpClient->request('POST', $this->apiUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->apiKey,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'senderId' => $this->senderId,
                'to' => $phone,
                'message' => $message,
            ],
            'timeout' => 15,
        ]);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new \RuntimeException(sprintf('L’envoi du SMS MTN a échoué (statut HTTP %d).', $response->getStatusCode()));
        }
    }
}
