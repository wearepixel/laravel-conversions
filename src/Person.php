<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Illuminate\Http\Request;

/**
 * Who converted. Pass plain values: each platform normalises and hashes what
 * it needs before anything leaves your server.
 */
final readonly class Person
{
    /**
     * @param  ?string  $phone  Include the country code, e.g. +61412345678.
     * @param  ?string  $country  Two-letter ISO code, e.g. AU.
     */
    public function __construct(
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $postcode = null,
        public ?string $country = null,
        public string|int|null $externalId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }

    /**
     * Values already set on this person win over the ones being merged in.
     */
    public function merge(self $other): self
    {
        return new self(...array_merge(
            array_filter(get_object_vars($other), fn (mixed $value) => $value !== null),
            array_filter(get_object_vars($this), fn (mixed $value) => $value !== null),
        ));
    }

    public function isBot(): bool
    {
        return $this->userAgent !== null
            && preg_match('/bot|crawl|spider|slurp|mediapartners|headless|lighthouse/i', $this->userAgent) === 1;
    }
}
