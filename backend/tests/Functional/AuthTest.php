<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

final class AuthTest extends ApiTestCase
{
    public function testRegistrationSendsOtpAndVerificationAllowsLogin(): void
    {
        $phone = '+242061234567';
        $this->register($phone);

        $code = $this->sms->lastCodeFor($phone);
        self::assertNotNull($code);
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->verifyOtp($phone);

        $token = $this->login($phone);
        self::assertNotEmpty($token);

        $this->getJson('/api/me', $token);
        self::assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        self::assertSame($phone, $data['user']['phone']);
        self::assertTrue($data['user']['phone_verified']);

        $this->postJson('/api/auth/logout', [], $token);
        self::assertResponseStatusCodeSame(204);
    }

    public function testLoginIsRefusedBeforePhoneVerification(): void
    {
        $phone = '+242061234568';
        $this->register($phone);

        $this->postJson('/api/auth/login', [
            'phone' => $phone,
            'password' => 'MotDePasse123!',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Numéro de téléphone non vérifié.', $this->jsonResponse()['error']);

        $this->verifyOtp($phone);

        $this->postJson('/api/auth/login', [
            'phone' => $phone,
            'password' => 'MotDePasse123!',
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertArrayHasKey('token', $this->jsonResponse());
    }

    public function testMeRejectsMissingOrInvalidToken(): void
    {
        $this->getJson('/api/me');
        self::assertResponseStatusCodeSame(401);

        $this->getJson('/api/me', 'token-invalide');
        self::assertResponseStatusCodeSame(401);
    }

    public function testOtpCodeIsLimitedToFiveAttempts(): void
    {
        $phone = '+242061234569';
        $this->register($phone);

        for ($i = 0; $i < 5; ++$i) {
            $this->postJson('/api/auth/verify-otp', [
                'phone' => $phone,
                'code' => '000000',
            ]);
            self::assertResponseStatusCodeSame(400);
        }

        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'code' => '000000',
        ]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testResendOtpInvalidatesPreviousCode(): void
    {
        $phone = '+242061234570';
        $this->register($phone);
        $firstCode = $this->sms->lastCodeFor($phone);
        self::assertNotNull($firstCode);

        $this->postJson('/api/auth/resend-otp', ['phone' => $phone]);
        self::assertResponseStatusCodeSame(200);

        $secondCode = $this->sms->lastCodeFor($phone);
        self::assertNotNull($secondCode);

        if ($firstCode !== $secondCode) {
            $this->postJson('/api/auth/verify-otp', [
                'phone' => $phone,
                'code' => $firstCode,
            ]);
            self::assertResponseStatusCodeSame(400);
        }

        $this->postJson('/api/auth/verify-otp', [
            'phone' => $phone,
            'code' => $secondCode,
        ]);
        self::assertResponseStatusCodeSame(200);
    }

    public function testLoginIsRateLimited(): void
    {
        $phone = '+242061234571';
        $this->registerAndVerify($phone);

        for ($i = 0; $i < 5; ++$i) {
            $this->postJson('/api/auth/login', [
                'phone' => $phone,
                'password' => 'MauvaisMotDePasse!',
            ]);
            self::assertResponseStatusCodeSame(401);
        }

        $this->postJson('/api/auth/login', [
            'phone' => $phone,
            'password' => 'MotDePasse123!',
        ]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testRegistrationValidationErrors(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'A',
            'phone' => 'abc',
            'password' => 'court',
        ]);
        self::assertResponseStatusCodeSame(422);
        $data = $this->jsonResponse();
        self::assertArrayHasKey('details', $data);
    }
}
