<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Item;
use Wearepixel\Conversions\Person;
use Wearepixel\Conversions\Source;
use Wearepixel\Conversions\Support\Hasher;

/**
 * @see https://developers.facebook.com/docs/marketing-api/conversions-api
 */
final class Meta extends AbstractPlatform
{
    protected const array REQUIRED = ['pixel_id', 'access_token'];

    protected const array STANDARD_EVENTS = [
        'purchase' => 'Purchase',
        'lead' => 'Lead',
        'add_to_cart' => 'AddToCart',
        'initiate_checkout' => 'InitiateCheckout',
        'add_payment_info' => 'AddPaymentInfo',
        'complete_registration' => 'CompleteRegistration',
        'view_content' => 'ViewContent',
        'search' => 'Search',
        'subscribe' => 'Subscribe',
        'contact' => 'Contact',
        'schedule' => 'Schedule',
    ];

    public function attributes(ClickIds $clickIds): bool
    {
        return $clickIds->has('fbc');
    }

    /**
     * @see https://developers.facebook.com/docs/marketing-api/conversions-api/parameters/server-event#event-time
     */
    protected function maxAgeDays(Conversion $conversion): int
    {
        return $conversion->source === Source::InStore ? 62 : 7;
    }

    public function send(Conversion $conversion): void
    {
        $event = self::withoutEmpty([
            'event_name' => $this->eventName($conversion),
            'event_time' => $conversion->occurredAt->getTimestamp(),
            'event_id' => $conversion->id,
            'event_source_url' => $conversion->url,
            'action_source' => $this->actionSource($conversion->source),
            'user_data' => $this->userData($conversion->person, $conversion->clickIds),
            'custom_data' => $this->customData($conversion, $this->items($conversion)),
        ]);

        $response = $this->http()->post(
            sprintf('https://graph.facebook.com/%s/%s/events', rawurlencode((string) $this->config['api_version']), rawurlencode((string) $this->config['pixel_id'])),
            self::withoutEmpty([
                'data' => [$event],
                'test_event_code' => $this->config['test_event_code'] ?? null,
                'access_token' => $this->config['access_token'],
            ]),
        );

        $this->ensureSuccessful($response);
    }

    protected function customEventName(Conversion $conversion): string
    {
        return $conversion->event;
    }

    /**
     * @see https://developers.facebook.com/docs/marketing-api/conversions-api/parameters/custom-data
     *
     * @return array<string, mixed>
     */
    private function items(Conversion $conversion): array
    {
        $items = array_filter($conversion->items, fn (Item $item) => $item->id !== null);

        if ($items === []) {
            return [];
        }

        return self::withoutEmpty([
            'content_type' => 'product',
            'content_ids' => array_values(array_map(fn (Item $item) => $item->id, $items)),
            'contents' => array_values(array_map(fn (Item $item) => self::withoutEmpty([
                'id' => $item->id,
                'quantity' => $item->quantity,
                'item_price' => $item->price,
            ]), $items)),
            // Meta takes num_items on InitiateCheckout only.
            'num_items' => $this->eventName($conversion) === 'InitiateCheckout'
                ? array_sum(array_map(fn (Item $item) => $item->quantity, $conversion->items))
                : null,
        ]);
    }

    private function actionSource(Source $source): string
    {
        return match ($source) {
            Source::Website => 'website',
            Source::App => 'app',
            Source::PhoneCall => 'phone_call',
            Source::InStore => 'physical_store',
            Source::Other => 'other',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function userData(Person $person, ClickIds $clickIds): array
    {
        return self::withoutEmpty([
            'em' => $person->email !== null ? [Hasher::email($person->email)] : null,
            'ph' => $person->phone !== null ? [Hasher::phoneDigits($person->phone)] : null,
            'fn' => $person->firstName !== null ? [Hasher::name($person->firstName)] : null,
            'ln' => $person->lastName !== null ? [Hasher::name($person->lastName)] : null,
            'ct' => $person->city !== null ? [Hasher::compact($person->city)] : null,
            'st' => $person->state !== null ? [Hasher::compact($person->state)] : null,
            'zp' => $person->postcode !== null ? [Hasher::postcode($person->postcode)] : null,
            'country' => $person->country !== null ? [Hasher::compact($person->country)] : null,
            'external_id' => $person->externalId !== null ? [Hasher::sha256($person->externalId)] : null,
            'client_ip_address' => $person->ipAddress,
            'client_user_agent' => $person->userAgent,
            'fbc' => $clickIds->get('fbc'),
            'fbp' => $clickIds->get('fbp'),
        ]);
    }
}
