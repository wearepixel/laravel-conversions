<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Item;
use Wearepixel\Conversions\Person;
use Wearepixel\Conversions\Source;
use Wearepixel\Conversions\Support\Currency;
use Wearepixel\Conversions\Support\Hasher;

/**
 * @see https://developers.openai.com/ads/conversions-api
 */
final class OpenAiAds extends AbstractPlatform
{
    protected const array REQUIRED = ['pixel_id', 'api_key'];

    protected const array STANDARD_EVENTS = [
        'purchase' => 'order_created',
        'lead' => 'lead_created',
        'add_to_cart' => 'items_added',
        'initiate_checkout' => 'checkout_started',
        'complete_registration' => 'registration_completed',
        'view_content' => 'contents_viewed',
        'subscribe' => 'subscription_created',
        'schedule' => 'appointment_scheduled',
    ];

    /**
     * Each event type is only accepted with its own shape of `data`.
     *
     * @see https://developers.openai.com/ads/supported-events
     */
    private const array DATA_TYPES = [
        'appointment_scheduled' => 'customer_action',
        'checkout_started' => 'contents',
        'contents_viewed' => 'contents',
        'custom' => 'custom',
        'items_added' => 'contents',
        'lead_created' => 'customer_action',
        'order_created' => 'contents',
        'page_viewed' => 'contents',
        'registration_completed' => 'customer_action',
        'subscription_created' => 'plan_enrollment',
        'trial_started' => 'plan_enrollment',
    ];

    private const string CUSTOM = 'custom';

    public function attributes(ClickIds $clickIds): bool
    {
        return $clickIds->has('oppref');
    }

    public function rejects(Conversion $conversion): ?string
    {
        if ($reason = parent::rejects($conversion)) {
            return $reason;
        }

        if ($this->type($conversion) === self::CUSTOM && preg_match('/^[a-z0-9](?:[a-z0-9_-]{0,62}[a-z0-9])?$/D', $this->customName($conversion)) !== 1) {
            return 'OpenAI Ads only takes a custom event named with up to 64 letters, digits, underscores or hyphens.';
        }

        if ($conversion->source === Source::Website && ! $this->isAbsoluteUrl($conversion->url)) {
            return 'OpenAI Ads needs the page URL for a website conversion.';
        }

        return null;
    }

    public function send(Conversion $conversion): void
    {
        $type = $this->type($conversion);

        $event = self::withoutEmpty([
            'id' => $conversion->id,
            'type' => $type,
            'custom_event_name' => $type === self::CUSTOM ? $this->customName($conversion) : null,
            'timestamp_ms' => $conversion->occurredAt->getTimestampMs(),
            'source_url' => $this->isAbsoluteUrl($conversion->url) ? $conversion->url : null,
            'action_source' => $this->actionSource($conversion->source),
            'oppref' => $conversion->clickIds->get('oppref'),
            'user' => $this->user($conversion->person, $conversion->clickIds),
            'data' => self::withoutEmpty([
                'type' => self::DATA_TYPES[$type],
                'amount' => $conversion->value !== null && $conversion->currency !== null
                    ? Currency::minorUnits($conversion->value, $conversion->currency)
                    : null,
                'currency' => $conversion->value !== null && $conversion->currency !== null
                    ? strtoupper($conversion->currency)
                    : null,
                'contents' => self::DATA_TYPES[$type] !== 'customer_action' ? $this->items($conversion) : null,
            ]),
        ]);

        $response = $this->http()
            ->withToken($this->config['api_key'])
            ->withQueryParameters(['pid' => $this->config['pixel_id']])
            ->post('https://bzr.openai.com/v1/events', ['events' => [$event]]);

        $this->ensureSuccessful($response);
    }

    protected function maxAgeDays(Conversion $conversion): int
    {
        return 7;
    }

    protected function customEventName(Conversion $conversion): string
    {
        return self::CUSTOM;
    }

    /**
     * An event renamed in the config to something OpenAI Ads has no type for is sent as a custom event of that name.
     */
    private function type(Conversion $conversion): string
    {
        $name = (string) $this->eventName($conversion);

        return isset(self::DATA_TYPES[$name]) ? $name : self::CUSTOM;
    }

    private function customName(Conversion $conversion): string
    {
        $name = (string) $this->eventName($conversion);

        return strtolower($name === self::CUSTOM ? $conversion->event : $name);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(Conversion $conversion): array
    {
        $currency = $conversion->currency;

        return array_map(fn (Item $item) => self::withoutEmpty([
            'id' => $item->id,
            'name' => $item->name,
            'content_type' => 'product',
            'quantity' => $item->quantity,
            'amount' => $item->price !== null && $currency !== null ? Currency::minorUnits($item->price, $currency) : null,
            'currency' => $item->price !== null ? $currency : null,
        ]), $conversion->items);
    }

    private function actionSource(Source $source): string
    {
        return match ($source) {
            Source::Website => 'web',
            Source::App => 'mobile_app',
            Source::PhoneCall => 'phone_call',
            Source::InStore => 'physical_store',
            Source::Other => 'other',
        };
    }

    private function isAbsoluteUrl(?string $url): bool
    {
        return $url !== null && preg_match('#^https?://[^/\s]+#i', $url) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function user(Person $person, ClickIds $clickIds): array
    {
        return self::withoutEmpty([
            'emails_sha256' => $person->email !== null ? [Hasher::email($person->email)] : null,
            'phone_numbers_sha256' => $person->phone !== null ? [Hasher::phoneDigits($person->phone)] : null,
            'external_ids_sha256' => $person->externalId !== null ? [Hasher::sha256($person->externalId)] : null,
            'first_names_sha256' => $person->firstName !== null ? [Hasher::name($person->firstName)] : null,
            'last_names_sha256' => $person->lastName !== null ? [Hasher::name($person->lastName)] : null,
            'cities' => $person->city !== null ? [$person->city] : null,
            'regions' => $person->state !== null ? [$person->state] : null,
            'postal_codes' => $person->postcode !== null ? [$person->postcode] : null,
            'countries' => $person->country !== null ? [strtoupper($person->country)] : null,
            'obref' => $clickIds->get('obref'),
            'ip_address' => $person->ipAddress,
            'user_agent' => $person->userAgent,
        ]);
    }
}
