<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

/**
 * Where a conversion goes, and why each other platform was left out.
 */
final readonly class Plan
{
    /**
     * @param  list<string>  $platforms
     * @param  array<string, string>  $skipped  Reason keyed by platform name.
     * @param  list<string>  $warnings  Setup mistakes that kept the conversion from going where it was asked to, logged when it is sent.
     */
    public function __construct(
        public Conversion $conversion,
        public array $platforms,
        public array $skipped,
        public array $warnings = [],
    ) {}

    public function sendsTo(string $platform): bool
    {
        return in_array($platform, $this->platforms, true);
    }

    public function reasonSkipped(string $platform): ?string
    {
        return $this->skipped[$platform] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->platforms === [];
    }
}
