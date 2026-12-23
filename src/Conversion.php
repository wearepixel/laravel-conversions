<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Wearepixel\Conversions\Support\Currency;

/**
 * @method static self purchase()
 * @method static self lead()
 * @method static self addToCart()
 * @method static self initiateCheckout()
 * @method static self addPaymentInfo()
 * @method static self completeRegistration()
 * @method static self viewContent()
 * @method static self search()
 * @method static self subscribe()
 * @method static self contact()
 * @method static self schedule()
 */
final readonly class Conversion
{
    /**
     * @param  array<string, mixed>  $properties
     * @param  list<Item>  $items
     * @param  array<string, array<string, mixed>>  $platformProperties  Keyed by platform name.
     */
    private function __construct(
        public string $event,
        public string $id,
        public CarbonImmutable $occurredAt,
        public Person $person,
        public ClickIds $clickIds,
        public Source $source = Source::Website,
        public ?float $value = null,
        public ?string $currency = null,
        public ?string $orderId = null,
        public ?string $url = null,
        public array $properties = [],
        public array $items = [],
        public array $platformProperties = [],
    ) {}

    public static function make(Event|string $event): self
    {
        return new self(
            event: $event instanceof Event ? $event->value : $event,
            id: (string) Str::uuid(),
            occurredAt: CarbonImmutable::now(),
            person: new Person,
            clickIds: ClickIds::none(),
        );
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public static function __callStatic(string $method, array $arguments): self
    {
        return self::make(Event::from(Str::snake($method)));
    }

    /**
     * Send the same ID with the matching browser event so the platform counts the pair once.
     */
    public function id(string $id): self
    {
        return $this->with(['id' => $id]);
    }

    public function at(DateTimeInterface $occurredAt): self
    {
        return $this->with(['occurredAt' => CarbonImmutable::instance($occurredAt)]);
    }

    /**
     * An amount or currency code that is not real is logged and left off, so a tracking mistake cannot stop a checkout.
     *
     * @param  float|int|string  $value  A decimal amount. Eloquent's decimal cast gives a string.
     * @param  ?string  $currency  Three-letter ISO 4217 code, e.g. AUD.
     */
    public function value(float|int|string $value, ?string $currency = null): self
    {
        return $this->withAmount($value, $currency);
    }

    public function orderId(string|int $orderId): self
    {
        return $this->with(['orderId' => (string) $orderId]);
    }

    public function url(string $url): self
    {
        return $this->with(['url' => self::withoutCredentials($url)]);
    }

    public function source(Source $source): self
    {
        return $this->with(['source' => $source]);
    }

    public function person(Person $person): self
    {
        return $this->with(['person' => $person->merge($this->person)]);
    }

    public function clickIds(ClickIds $clickIds): self
    {
        return $this->with(['clickIds' => $clickIds->merge($this->clickIds)]);
    }

    public function item(Item $item): self
    {
        return $this->with(['items' => [...$this->items, $item]]);
    }

    /**
     * Add the products the conversion is for. Each platform is sent them in its own shape.
     *
     * @param  iterable<Item>  $items
     */
    public function items(iterable $items): self
    {
        $conversion = $this;

        foreach ($items as $item) {
            $conversion = $conversion->item($item);
        }

        return $conversion;
    }

    /**
     * Extra fields sent as they are to platforms that take custom data (Meta and TikTok).
     *
     * A value, currency or order_id given here is the same as calling value() or orderId(),
     * so every platform receives it.
     *
     * @param  array<string, mixed>  $properties
     * @param  ?string  $for  Send these to one platform only, where they win over everything else.
     */
    public function properties(array $properties, ?string $for = null): self
    {
        if ($for !== null) {
            return $this->with(['platformProperties' => [
                ...$this->platformProperties,
                $for => [...$this->propertiesFor($for), ...$properties],
            ]]);
        }

        $conversion = $this
            ->with(['properties' => [...$this->properties, ...Arr::except($properties, ['value', 'currency', 'order_id'])]])
            ->withAmount($properties['value'] ?? null, $properties['currency'] ?? null);

        $orderId = $properties['order_id'] ?? null;

        return (is_string($orderId) && $orderId !== '') || is_int($orderId) ? $conversion->orderId($orderId) : $conversion;
    }

    /**
     * @return array<string, mixed>
     */
    public function propertiesFor(string $platform): array
    {
        return $this->platformProperties[$platform] ?? [];
    }

    /**
     * Fill the IP address, user agent, click IDs and page URL from a request.
     * Anything already set on the conversion is kept.
     */
    public function fromRequest(?Request $request = null): self
    {
        $request ??= request();

        return $this->with([
            'person' => $this->person->merge(Person::fromRequest($request)),
            'clickIds' => $this->clickIds->merge(ClickIds::fromRequest($request)),
            'url' => $this->url ?? self::pageUrl($request),
        ]);
    }

    public function is(Event|string $event): bool
    {
        return $this->event === ($event instanceof Event ? $event->value : $event);
    }

    public function standardEvent(): ?Event
    {
        return Event::tryFrom($this->event);
    }

    /**
     * A Livewire request is posted to Livewire's own endpoint, so the page the visitor is on is the referer.
     */
    private static function pageUrl(Request $request): string
    {
        $referer = $request->headers->get('referer');

        if ($request->hasHeader('X-Livewire') && is_string($referer) && $referer !== '') {
            return self::withoutCredentials(strtok($referer, '?#') ?: $request->url());
        }

        return $request->url();
    }

    private static function withoutCredentials(string $url): string
    {
        return (string) preg_replace('#^([a-z][a-z0-9+.-]*:)?//[^/?\#]*@#i', '$1//', trim($url));
    }

    private function withAmount(mixed $value, mixed $currency): self
    {
        $code = is_string($currency) ? strtoupper(trim($currency)) : $currency;

        if (($value !== null && ! Currency::isRealAmount($value)) || ($code !== null && ! Currency::isCode($code))) {
            rescue(fn () => Log::warning('Conversion value left off: it needs a real amount and a three-letter currency code.', [
                'event' => $this->event,
                'value' => is_scalar($value) ? var_export($value, true) : get_debug_type($value),
                'currency' => is_scalar($code) ? $code : get_debug_type($code),
            ]), report: false);

            return $this;
        }

        return $this->with([
            'value' => $value === null ? $this->value : (float) $value,
            'currency' => $code ?? $this->currency,
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
