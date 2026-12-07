<?php

namespace App\Services\Publishing;

final readonly class PublishResult
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const UNSUPPORTED = 'unsupported';

    public function __construct(
        public string $status,
        public ?string $message = null,
    ) {
    }

    public static function success(?string $message = null): self
    {
        return new self(self::SUCCESS, $message);
    }

    public static function failed(string $message): self
    {
        return new self(self::FAILED, $message);
    }

    public static function unsupported(string $message): self
    {
        return new self(self::UNSUPPORTED, $message);
    }

    public function successful(): bool
    {
        return $this->status === self::SUCCESS;
    }
}