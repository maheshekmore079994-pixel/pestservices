<?php

namespace App\Domain\Messaging;

final class GatewayResult
{
    private function __construct(
        public readonly string $status,
        public readonly ?string $providerMessageId,
        public readonly ?string $error,
    ) {}

    public static function sent(?string $providerMessageId): self
    {
        return new self('sent', $providerMessageId, null);
    }

    /** Written to the application log only; nothing reached a phone. */
    public static function logged(): self
    {
        return new self('logged', null, null);
    }

    public static function failed(string $error): self
    {
        return new self('failed', null, mb_substr($error, 0, 2000));
    }
}
