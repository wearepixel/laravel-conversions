<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Source;
use Wearepixel\Conversions\Support\Hasher;

final class OpenAiAds extends AbstractPlatform
{
    protected const array REQUIRED = ['pixel_id', 'api_key'];

    protected const array STANDARD_EVENTS = [
        'lead' => 'lead_created',
        'schedule' => 'appointment_scheduled',
        'purchase' => 'order_created',
    ];

    /** Every event type other than these describes an action taken by the customer. */
    private const array CONTENTS_EVENTS = ['order_created'];

    public function attributes(ClickIds $clickIds): bool
    {
        return $clickIds->has('oppref');
    }

    public function send(Conversion $conversion): void
    {
        $type = (string) $this->eventName($conversion);

        $event = self::withoutEmpty([
            'id' => $conversion->id,
            'type' => $type,
            'timestamp_ms' => $conversion->occurredAt->getTimestampMs(),
            'source_url' => $conversion->url,
            'action_source' => $conversion->source === Source::App ? 'app' : 'web',
            'oppref' => $conversion->clickIds->get('oppref'),
            'user' => self::withoutEmpty([
                'emails_sha256' => $conversion->person->email !== null ? [Hasher::email($conversion->person->email)] : null,
                'obref' => $conversion->clickIds->get('obref'),
                'ip_address' => $conversion->person->ipAddress,
                'user_agent' => $conversion->person->userAgent,
            ]),
            'data' => self::withoutEmpty([
                'type' => in_array($type, self::CONTENTS_EVENTS, true) ? 'contents' : 'customer_action',
                'amount' => $conversion->value !== null && $conversion->currency !== null
                    ? (int) round($conversion->value * 100)
                    : null,
                'currency' => $conversion->value !== null ? $conversion->currency : null,
            ]),
        ]);

        $response = $this->http()
            ->withToken($this->config['api_key'])
            ->withQueryParameters(['pid' => $this->config['pixel_id']])
            ->post('https://bzr.openai.com/v1/events', ['events' => [$event]]);

        $this->ensureSuccessful($response);
    }
}
