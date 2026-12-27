<?php

namespace App\Security;

use App\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

final class JwtTokenService
{
    public function __construct(
        private readonly string $secret,
        private readonly int $ttl,
    ) {
        if ('' === trim($this->secret)) {
            throw new \InvalidArgumentException('JWT_SECRET doit être défini.');
        }
        if ($this->ttl <= 0) {
            throw new \InvalidArgumentException('JWT_TTL doit être un entier positif.');
        }
    }

    public function issue(User $user): string
    {
        $now = time();

        return JWT::encode([
            'sub' => (string) $user->getId(),
            'phone' => $user->getPhone(),
            'roles' => $user->getRoles(),
            'iat' => $now,
            'exp' => $now + $this->ttl,
            'jti' => bin2hex(random_bytes(16)),
        ], $this->secret, 'HS256');
    }

    /**
     * @return array<string, mixed>
     */
    public function decode(string $token): array
    {
        $decoded = JWT::decode($token, new Key($this->secret, 'HS256'));

        return (array) $decoded;
    }

    public function getTtl(): int
    {
        return $this->ttl;
    }
}
