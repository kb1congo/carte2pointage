<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

final class HealthTest extends ApiTestCase
{
    public function testHealthEndpoint(): void
    {
        $this->getJson('/api/health');
        self::assertResponseIsSuccessful();
        self::assertSame('ok', $this->jsonResponse()['status']);
    }

    public function testDatabaseHealthEndpoint(): void
    {
        $this->getJson('/api/health/database');
        self::assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        self::assertSame('ok', $data['status']);
        self::assertSame('connected', $data['database']);
    }
}
