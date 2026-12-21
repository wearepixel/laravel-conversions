<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use JsonSerializable;

/**
 * The identifiers an ad platform attaches to a click, which is how that
 * platform later matches a conversion back to its ad.
 *
 * @implements Arrayable<string, string>
 */
final readonly class ClickIds implements Arrayable, JsonSerializable
{
    public const array KEYS = [
        'fbc', 'fbp',
        'gclid', 'gbraid', 'wbraid',
        'ttclid', 'ttp',
        'li_fat_id',
        'oppref', 'obref',
    ];

    /** Cookies the platforms' own browser scripts set, mapped to the key each one fills. */
    public const array PLATFORM_COOKIES = [
        '_fbc' => 'fbc',
        '_fbp' => 'fbp',
        '_ttp' => 'ttp',
        'ttclid' => 'ttclid',
        'li_fat_id' => 'li_fat_id',
        '__oppref' => 'oppref',
        '__obref' => 'obref',
    ];

    private const array QUERY_PARAMETERS = ['gclid', 'gbraid', 'wbraid', 'ttclid', 'li_fat_id', 'oppref'];

    private const int MAX_LENGTH = 512;

    /** @var array<string, string> */
    private array $ids;

    /**
     * @param  array<array-key, mixed>  $ids
     */
    private function __construct(array $ids)
    {
        $clean = [];

        foreach (self::KEYS as $key) {
            $value = $ids[$key] ?? null;

            if (is_string($value) && $value !== '' && strlen($value) <= self::MAX_LENGTH && ctype_graph($value)) {
                $clean[$key] = $value;
            }
        }

        $this->ids = $clean;
    }

    /**
     * @param  array<array-key, mixed>  $ids
     */
    public static function fromArray(array $ids): self
    {
        return new self($ids);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * The query string describes this visit, so it wins over the platforms'
     * cookies, which win over what an earlier visit stored.
     */
    public static function fromRequest(Request $request): self
    {
        $cookies = array_filter($request->cookies->all(), is_string(...));
        $query = array_filter($request->query->all(), is_string(...));

        $stored = json_decode($cookies[config('conversions.cookie.name', 'conversions_click_ids')] ?? '', true);
        $ids = is_array($stored) ? $stored : [];

        foreach (self::PLATFORM_COOKIES as $cookie => $key) {
            $ids[$key] = $cookies[$cookie] ?? $ids[$key] ?? null;
        }

        // Google's tag stores the click ID as GCL.<timestamp>.<gclid>.
        $googleCookie = explode('.', $cookies['_gcl_aw'] ?? '', 3);
        $ids['gclid'] = $googleCookie[2] ?? $ids['gclid'] ?? null;

        foreach (self::QUERY_PARAMETERS as $parameter) {
            $ids[$parameter] = $query[$parameter] ?? $ids[$parameter] ?? null;
        }

        $fbclid = $query['fbclid'] ?? '';

        $heldFbc = $ids['fbc'] ?? null;

        // Meta wants the time the click was first seen, so an fbc already held for this fbclid is kept.
        if ($fbclid !== '' && ! (is_string($heldFbc) && str_ends_with($heldFbc, '.'.$fbclid))) {
            $ids['fbc'] = 'fb.1.'.now()->getTimestampMs().'.'.$fbclid;
        }

        return new self($ids);
    }

    public function get(string $key): ?string
    {
        return $this->ids[$key] ?? null;
    }

    public function has(string ...$keys): bool
    {
        return array_any($keys, fn (string $key) => isset($this->ids[$key]));
    }

    /**
     * Values already set here win over the ones being merged in.
     */
    public function merge(self $other): self
    {
        return new self([...$other->ids, ...$this->ids]);
    }

    public function isEmpty(): bool
    {
        return $this->ids === [];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->ids;
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return $this->ids;
    }
}
