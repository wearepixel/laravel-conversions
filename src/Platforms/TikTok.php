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
 * @see https://business-api.tiktok.com/portal/docs?id=1771100865818625
 */
final class TikTok extends AbstractPlatform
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
        return $clickIds->has('ttclid');
    }

    public function rejects(Conversion $conversion): ?string
    {
        if ($conversion->source === Source::App) {
            return 'TikTok takes app conversions against a TikTok App ID, which this package does not send.';
        }

        return parent::rejects($conversion);
    }

    public function send(Conversion $conversion): void
    {
        $event = self::withoutEmpty([
            'event' => $this->eventName($conversion),
            'event_time' => $conversion->occurredAt->getTimestamp(),
            'event_id' => $conversion->id,
            'user' => $this->user($conversion->person, $conversion->clickIds),
            'page' => self::withoutEmpty(['url' => $conversion->url]),
            'properties' => $this->customData($conversion, $this->items($conversion)),
        ]);

        $response = $this->http()
            ->withHeader('Access-Token', $this->config['access_token'])
            ->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', self::withoutEmpty([
                'event_source' => 'web',
                'event_source_id' => $this->config['pixel_id'],
                'data' => [$event],
                'test_event_code' => $this->config['test_event_code'] ?? null,
            ]));

        $this->ensureSuccessful($response);

        // TikTok reports an error as a non-zero code in the body, and its documented examples do so with HTTP 200.
        if ((int) $response->json('code', 0) !== 0) {
            throw $this->failure($response);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function items(Conversion $conversion): array
    {
        if ($conversion->items === []) {
            return [];
        }

        return [
            'content_type' => 'product',
            'contents' => array_map(fn (Item $item) => self::withoutEmpty([
                'content_id' => $item->id,
                'content_name' => $item->name,
                'content_category' => $item->category,
                'brand' => $item->brand,
                'price' => $item->price,
                'quantity' => $item->quantity,
            ]), $conversion->items),
        ];
    }

    protected function customEventName(Conversion $conversion): string
    {
        return $conversion->event;
    }

    /**
     * @return array<string, mixed>
     */
    private function user(Person $person, ClickIds $clickIds): array
    {
        return self::withoutEmpty([
            'email' => $person->email !== null ? Hasher::email($person->email) : null,
            'phone' => $person->phone !== null ? Hasher::phoneE164($person->phone) : null,
            'external_id' => $person->externalId !== null ? Hasher::sha256($person->externalId) : null,
            'ip' => $person->ipAddress,
            'user_agent' => $person->userAgent,
            'ttclid' => $clickIds->get('ttclid'),
            'ttp' => $clickIds->get('ttp'),
        ]);
    }
}
