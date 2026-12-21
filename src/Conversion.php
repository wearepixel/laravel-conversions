<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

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
    /** Keeps every currency's minor-unit amount inside an integer. */
    private const float LARGEST_VALUE = 1e12;

    /**
     * @param  array<string, mixed>  $properties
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
     * @param  ?string  $currency  Three-letter ISO 4217 code, e.g. AUD.
     *
     * @throws InvalidArgumentException
     */
    public function value(float $value, ?string $currency = null): self
    {
        $currency = $currency === null ? $this->currency : strtoupper(trim($currency));

        if (! is_finite($value) || abs($value) > self::LARGEST_VALUE) {
            throw new InvalidArgumentException('A conversion value must be a real amount.');
        }

        if ($currency !== null && preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new InvalidArgumentException("[{$currency}] is not a three-letter currency code.");
        }

        return $this->with(['value' => $value, 'currency' => $currency]);
    }

    public function orderId(string $orderId): self
    {
        return $this->with(['orderId' => $orderId]);
    }

    public function url(string $url): self
    {
        return $this->with(['url' => $url]);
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

    /**
     * Extra fields sent to platforms that take custom data (Meta and TikTok).
     *
     * @param  array<string, mixed>  $properties
     */
    public function properties(array $properties): self
    {
        return $this->with(['properties' => [...$this->properties, ...$properties]]);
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
            return strtok($referer, '?#') ?: $request->url();
        }

        return $request->url();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
