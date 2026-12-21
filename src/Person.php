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
    private const int SHORTEST_PHONE_NUMBER = 6;

    public ?string $email;

    /** Include the country code, e.g. +61412345678. */
    public ?string $phone;

    public ?string $firstName;

    public ?string $lastName;

    public ?string $city;

    public ?string $state;

    public ?string $postcode;

    /** Two-letter ISO code, e.g. AU. */
    public ?string $country;

    public ?string $externalId;

    public ?string $ipAddress;

    public ?string $userAgent;

    public function __construct(
        ?string $email = null,
        ?string $phone = null,
        ?string $firstName = null,
        ?string $lastName = null,
        ?string $city = null,
        ?string $state = null,
        ?string $postcode = null,
        ?string $country = null,
        string|int|null $externalId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ) {
        $this->email = preg_match('/^[^@\s]+@[^@\s]+$/D', trim((string) $email)) === 1 ? self::filled($email) : null;
        $this->phone = strlen(ltrim((string) preg_replace('/\D/', '', (string) $phone), '0')) >= self::SHORTEST_PHONE_NUMBER ? self::filled($phone) : null;
        $this->firstName = self::named($firstName);
        $this->lastName = self::named($lastName);
        $this->city = self::filled($city);
        $this->state = self::filled($state);
        $this->postcode = self::filled($postcode);
        $this->country = self::filled($country);
        $this->externalId = self::filled($externalId === null ? null : (string) $externalId);
        $this->ipAddress = self::filled($ipAddress);
        $this->userAgent = self::filled($userAgent);
    }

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

    private static function named(?string $name): ?string
    {
        return preg_match('/[\p{L}\p{N}]/u', (string) $name) === 1 ? self::filled($name) : null;
    }

    /**
     * A blank value would otherwise be hashed and sent as if it identified someone.
     */
    private static function filled(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
