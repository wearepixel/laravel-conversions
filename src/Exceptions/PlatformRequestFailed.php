<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Exceptions;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use RuntimeException;

final class PlatformRequestFailed extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly string $platform,
        public readonly int $status,
        public readonly string $body,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(string $platform, Response $response): self
    {
        $body = Str::limit($response->body(), 1000);

        return new self(
            "The [{$platform}] platform rejected the conversion with HTTP {$response->status()}: {$body}",
            $platform,
            $response->status(),
            $body,
        );
    }

    /**
     * A rejected payload fails the same way on every attempt; rate limits and server errors may not.
     */
    public function isRetryable(): bool
    {
        return $this->status === 429 || $this->status >= 500;
    }
}
