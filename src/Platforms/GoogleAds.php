<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Illuminate\Support\Facades\Cache;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Item;
use Wearepixel\Conversions\Person;
use Wearepixel\Conversions\Source;
use Wearepixel\Conversions\Support\Hasher;

/**
 * Sends through the Data Manager API. The Google Ads API stopped accepting
 * new adopters of offline conversion imports on 2026-06-15.
 *
 * @see https://developers.google.com/data-manager/api
 * @see https://developers.google.com/ads/blog/posts/2026/05/changes-to-offline-click-conversion
 */
final class GoogleAds extends AbstractPlatform
{
    protected const array REQUIRED = ['customer_id', 'client_id', 'client_secret', 'refresh_token'];

    private const array CLICK_IDS = ['gclid', 'gbraid', 'wbraid'];

    public function attributes(ClickIds $clickIds): bool
    {
        return $clickIds->has(...self::CLICK_IDS);
    }

    public function rejects(Conversion $conversion): ?string
    {
        if ($reason = parent::rejects($conversion)) {
            return $reason;
        }

        if (! ctype_digit((string) $this->eventName($conversion))) {
            return "The conversion action ID for the [{$conversion->event}] event must be numeric.";
        }

        if ($this->adIdentifiers($conversion->clickIds) === [] && $this->userIdentifiers($conversion->person) === []) {
            return 'Google Ads needs a gclid, gbraid or wbraid click ID, or an email address or phone number, to match the conversion.';
        }

        return null;
    }

    public function send(Conversion $conversion): void
    {
        $conversionActionId = (string) $this->eventName($conversion);
        $customerId = $this->accountId($this->config['customer_id']);
        $reference = "conversion-action-{$conversionActionId}";
        $userIdentifiers = $this->userIdentifiers($conversion->person);

        $response = $this->http()
            ->withToken($this->accessToken())
            ->post('https://datamanager.googleapis.com/v1/events:ingest', self::withoutEmpty([
                'destinations' => [[
                    'reference' => $reference,
                    'operatingAccount' => ['accountId' => $customerId, 'accountType' => 'GOOGLE_ADS'],
                    // Optional in the reference, but Google's own examples set it even for a single account.
                    'loginAccount' => [
                        'accountId' => $this->accountId($this->config['login_customer_id'] ?? null) ?: $customerId,
                        'accountType' => 'GOOGLE_ADS',
                    ],
                    'productDestinationId' => $conversionActionId,
                ]],
                'events' => [self::withoutEmpty([
                    'destinationReferences' => [$reference],
                    'transactionId' => $conversion->orderId ?? $conversion->id,
                    'eventTimestamp' => $conversion->occurredAt->toIso8601String(),
                    'adIdentifiers' => $this->adIdentifiers($conversion->clickIds),
                    'userData' => self::withoutEmpty(['userIdentifiers' => $userIdentifiers]),
                    'currency' => $conversion->value !== null ? $conversion->currency : null,
                    'conversionValue' => $conversion->value,
                    'cartData' => self::withoutEmpty(['items' => $this->items($conversion)]),
                    'eventSource' => $this->eventSource($conversion->source),
                ])],
                // Says how the hashes below are written, and is only allowed alongside them.
                'encoding' => $userIdentifiers === [] ? null : 'HEX',
            ]));

        $this->ensureSuccessful($response);
    }

    /**
     * @return list<array<string, string>>
     */
    private function userIdentifiers(Person $person): array
    {
        $identifiers = [];

        if ($person->email !== null) {
            $identifiers[] = ['emailAddress' => Hasher::googleEmail($person->email)];
        }

        if ($person->phone !== null) {
            $identifiers[] = ['phoneNumber' => Hasher::phoneE164($person->phone)];
        }

        return $identifiers;
    }

    /**
     * @return array<string, string>
     */
    private function adIdentifiers(ClickIds $clickIds): array
    {
        $identifiers = [];

        foreach (self::CLICK_IDS as $key) {
            $value = $clickIds->get($key);

            if ($value !== null && preg_match('/^[A-Za-z0-9_-]{1,255}$/', $value) === 1) {
                $identifiers[$key] = $value;
            }
        }

        return $identifiers;
    }

    /**
     * @see https://developers.google.com/data-manager/api/reference/rest/v1/events/ingest
     *
     * @return list<array<string, mixed>>
     */
    private function items(Conversion $conversion): array
    {
        return array_map(fn (Item $item) => self::withoutEmpty([
            'itemId' => $item->id,
            // An int64, which Google's JSON writes as a string.
            'quantity' => (string) $item->quantity,
            'unitPrice' => $item->price,
        ]), $conversion->items);
    }

    private function eventSource(Source $source): string
    {
        return match ($source) {
            Source::Website => 'WEB',
            Source::App => 'APP',
            Source::PhoneCall => 'PHONE',
            Source::InStore => 'IN_STORE',
            Source::Other => 'OTHER',
        };
    }

    /**
     * Customer IDs are shown in Google Ads as 123-456-7890; the API takes the digits only.
     */
    private function accountId(mixed $id): string
    {
        return (string) preg_replace('/\D/', '', (string) $id);
    }

    private function accessToken(): string
    {
        $cacheKey = 'conversions:google:'.hash('sha256', (string) $this->config['refresh_token']);

        if (is_string($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        $response = $this->http()->asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'refresh_token' => $this->config['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful() || ! is_string($token = $response->json('access_token'))) {
            throw $this->failure($response);
        }

        Cache::put($cacheKey, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }
}
