<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Contracts;

use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Exceptions\PlatformRequestFailed;

interface Platform
{
    public function isConfigured(): bool;

    /**
     * Whether these click IDs show the visitor arrived from this platform's ads.
     */
    public function attributes(ClickIds $clickIds): bool;

    /**
     * Why this platform cannot take the conversion, or null when it can.
     */
    public function rejects(Conversion $conversion): ?string;

    /**
     * @throws PlatformRequestFailed
     */
    public function send(Conversion $conversion): void;
}
