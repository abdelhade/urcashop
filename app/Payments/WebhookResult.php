<?php

namespace App\Payments;

final class WebhookResult
{
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const IGNORED = 'ignored';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $outcome,
        public readonly ?string $reference = null,
        public readonly ?int $amountMinor = null,
        public readonly array $payload = [],
    ) {}

    public static function ignored(array $payload = []): self
    {
        return new self(self::IGNORED, payload: $payload);
    }
}
