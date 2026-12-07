<?php

namespace App\Services\Connectivity;

final readonly class ConnectivityResult
{
    public function __construct(
        public bool $online,
        public ?int $latencyMs,
        public string $method,
        public ?string $error = null,
    ) {
    }

    public static function online(int $latencyMs, string $method): self
    {
        return new self(true, max(0, $latencyMs), $method);
    }

    public static function offline(string $error, string $method): self
    {
        return new self(false, null, $method, $error);
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            'tcp' => 'port TCP',
            'ping' => 'ping',
            'vnnox' => 'status VNNOX',
            default => $this->method,
        };
    }
}