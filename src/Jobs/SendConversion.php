<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\ConversionsManager;
use Wearepixel\Conversions\Exceptions\PlatformRequestFailed;

/**
 * Encrypted because the payload holds the person's unhashed email, phone and IP address.
 */
final class SendConversion implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly Conversion $conversion,
        public readonly string $platform,
    ) {}

    public function handle(ConversionsManager $conversions): void
    {
        try {
            $conversions->deliver($this->conversion, $this->platform);
        } catch (PlatformRequestFailed $exception) {
            if ($exception->isRetryable()) {
                throw $exception;
            }

            $this->fail($exception);
        }
    }

    public function failed(Throwable $exception): void
    {
        app(ConversionsManager::class)->failed($this->conversion, $this->platform, $exception);
    }
}
