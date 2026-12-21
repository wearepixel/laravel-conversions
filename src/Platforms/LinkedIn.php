<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Platforms;

use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Support\Hasher;

/**
 * @see https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads-reporting/conversions-api
 */
final class LinkedIn extends AbstractPlatform
{
    protected const array REQUIRED = ['access_token', 'api_version'];

    public function attributes(ClickIds $clickIds): bool
    {
        return $clickIds->has('li_fat_id');
    }

    public function rejects(Conversion $conversion): ?string
    {
        if ($reason = parent::rejects($conversion)) {
            return $reason;
        }

        if (! ctype_digit((string) $this->eventName($conversion))) {
            return "The conversion ID for the [{$conversion->event}] event must be numeric.";
        }

        if ($conversion->person->email === null && ! $conversion->clickIds->has('li_fat_id')) {
            return 'LinkedIn needs an email address or a li_fat_id click ID to match the conversion to a member.';
        }

        return null;
    }

    protected function maxAgeDays(Conversion $conversion): int
    {
        return 90;
    }

    public function send(Conversion $conversion): void
    {
        $response = $this->http()
            ->withToken($this->config['access_token'])
            ->withHeaders([
                'Linkedin-Version' => (string) $this->config['api_version'],
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->post('https://api.linkedin.com/rest/conversionEvents', self::withoutEmpty([
                'conversion' => 'urn:lla:llaPartnerConversion:'.$this->eventName($conversion),
                'conversionHappenedAt' => $conversion->occurredAt->getTimestampMs(),
                'eventId' => $conversion->id,
                'user' => ['userIds' => $this->userIds($conversion)],
                'conversionValue' => $conversion->value !== null && $conversion->currency !== null
                    ? ['currencyCode' => $conversion->currency, 'amount' => number_format($conversion->value, 2, '.', '')]
                    : null,
            ]));

        $this->ensureSuccessful($response);
    }

    /**
     * @return list<array{idType: string, idValue: string}>
     */
    private function userIds(Conversion $conversion): array
    {
        $ids = [];

        if ($conversion->person->email !== null) {
            $ids[] = ['idType' => 'SHA256_EMAIL', 'idValue' => Hasher::email($conversion->person->email)];
        }

        if ($liFatId = $conversion->clickIds->get('li_fat_id')) {
            $ids[] = ['idType' => 'LINKEDIN_FIRST_PARTY_ADS_TRACKING_UUID', 'idValue' => $liFatId];
        }

        // LinkedIn documents this identifier as IPv4 only.
        if (filter_var($conversion->person->ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ids[] = ['idType' => 'PLAINTEXT_IP_ADDRESS', 'idValue' => $conversion->person->ipAddress];
        }

        return $ids;
    }
}
