<?php

namespace App\Provider\Sms;

interface SmsSenderInterface
{
    public function send(string $phone, string $message): void;
}
