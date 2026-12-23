[![Laravel Conversions](.github/banner.png)](https://wearepixel.com.au/docs/laravel-conversions)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wearepixel/laravel-conversions.svg)](https://packagist.org/packages/wearepixel/laravel-conversions)
[![Tests](https://img.shields.io/github/actions/workflow/status/wearepixel/laravel-conversions/tests.yml?label=tests)](https://github.com/wearepixel/laravel-conversions/actions/workflows/tests.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/wearepixel/laravel-conversions.svg)](https://packagist.org/packages/wearepixel/laravel-conversions)
[![Total Downloads](https://img.shields.io/packagist/dt/wearepixel/laravel-conversions.svg)](https://packagist.org/packages/wearepixel/laravel-conversions)
[![License](https://img.shields.io/packagist/l/wearepixel/laravel-conversions.svg)](https://packagist.org/packages/wearepixel/laravel-conversions)

Send server-side conversions from your Laravel app to Meta, TikTok, Google Ads, LinkedIn and OpenAI Ads with one call. Full documentation is at [wearepixel.com.au/docs/laravel-conversions](https://wearepixel.com.au/docs/laravel-conversions).

You describe the conversion once. The package works out which platforms can take it, shapes and hashes the payload for each, and sends each one on its own queued job.

```php
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Person;

Conversions::send(
    Conversion::purchase()
        ->id($order->uuid)
        ->value($order->total, 'AUD')
        ->orderId($order->number)
        ->person(new Person(email: $order->email, phone: $order->phone))
        ->fromRequest()
);
```

## Supported platforms

| Platform | API it sends through | Used live |
| -------- | -------------------- | --------- |
| Meta (Facebook and Instagram) | Conversions API | Yes |
| TikTok | Events API | Not yet |
| Google Ads | Data Manager API | Not yet |
| LinkedIn | Conversions API | Not yet |
| OpenAI Ads | Conversions API | Not yet |

Those marked "Not yet" are built to the platform's published API and tested against faked responses, but we have not run them on a live ad account. If you do, [tell us how it went](https://github.com/wearepixel/laravel-conversions/issues). You can also [add your own platform](#adding-a-platform).

## Requirements

- PHP 8.4+
- Laravel 12 or 13

## Installation

```bash
composer require wearepixel/laravel-conversions
php artisan vendor:publish --tag=conversions-config
```

Add the middleware to your `web` group in `bootstrap/app.php`. It keeps the ad click IDs a visitor arrived with (`gclid`, `fbclid`, `ttclid`, `li_fat_id`, `oppref`) in a first-party cookie for 90 days, so a conversion on a later visit still carries them.

```php
use Wearepixel\Conversions\Http\Middleware\CaptureClickIds;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [CaptureClickIds::class]);
})
```

## Configuration

Set the credentials for the platforms you use. A platform with no credentials is skipped, so leaving its variables unset is how you turn it off.

```dotenv
META_PIXEL_ID=
META_ACCESS_TOKEN=

CONVERSIONS_PHONE_COUNTRY_CODE=61   # added to phone numbers written the local way, e.g. 0412 345 678

TIKTOK_PIXEL_ID=
TIKTOK_ACCESS_TOKEN=

GOOGLE_ADS_CUSTOMER_ID=
GOOGLE_ADS_CLIENT_ID=
GOOGLE_ADS_CLIENT_SECRET=
GOOGLE_ADS_REFRESH_TOKEN=

LINKEDIN_ACCESS_TOKEN=

OPENAI_ADS_PIXEL_ID=
OPENAI_ADS_API_KEY=
```

To watch events arrive while you set up, copy the code from the platform's Test events tab into `META_TEST_EVENT_CODE` or `TIKTOK_TEST_EVENT_CODE`. It is not a sandbox: Meta still uses those events for ads measurement and targeting. Remove the code in production.

Google Ads and LinkedIn have no standard events. Each conversion is an ID you create in the ad account, so an event only reaches them once its ID is listed in the `events` config:

```php
// config/conversions.php
'events' => [
    'purchase' => [
        'google' => env('GOOGLE_ADS_PURCHASE_ACTION_ID'),
        'linkedin' => env('LINKEDIN_PURCHASE_CONVERSION_ID'),
    ],
    'lead' => [
        'google' => env('GOOGLE_ADS_LEAD_ACTION_ID'),
        'linkedin' => env('LINKEDIN_LEAD_CONVERSION_ID'),
        'tiktok' => false,          // never send leads to TikTok
        'meta' => 'SubmitApplication', // send it under a different name
    ],
],
```

## Usage

### Describing a conversion

```php
$conversion = Conversion::lead()            // or Conversion::make('StartSelling') for a custom event
    ->id($lead->uuid)                       // send the same ID with the browser event to deduplicate
    ->value(250.00, 'AUD')
    ->person(new Person(
        email: $lead->email,
        phone: $lead->phone,                // +61412345678, or 0412 345 678 with CONVERSIONS_PHONE_COUNTRY_CODE set
        firstName: $lead->first_name,
        lastName: $lead->last_name,
        city: 'Brisbane', state: 'QLD', postcode: '4000', country: 'AU',
        externalId: $lead->id,
    ))
    ->fromRequest();                        // IP address, user agent, click IDs and page URL
```

Pass plain values. Emails, phone numbers, names and addresses are normalised and SHA-256 hashed for each platform before they leave your server.

The standard events are `purchase`, `lead`, `addToCart`, `initiateCheckout`, `addPaymentInfo`, `completeRegistration`, `viewContent`, `search`, `subscribe`, `contact` and `schedule`.

### Products

Describe the products once. Each platform is sent them under its own field names.

```php
use Wearepixel\Conversions\Item;

Conversion::purchase()
    ->value($order->total, 'AUD')
    ->items($order->lines->map(fn ($line) => new Item(
        id: $line->product_id,
        name: $line->name,
        price: $line->unit_price,           // the price of one
        quantity: $line->quantity,
        category: $line->category,
        brand: $line->brand,
    )));
```

| | Meta | TikTok | Google Ads | OpenAI Ads |
| - | ---- | ------ | ---------- | ---------- |
| List | `contents`, `content_ids` | `contents` | `cartData.items` | `contents` |
| `id` | `id` | `content_id` | `itemId` | `id` |
| `name` | - | `content_name` | - | `name` |
| `price` | `item_price` | `price` | `unitPrice` | `amount`, in cents |
| `quantity` | `quantity` | `quantity` | `quantity` | `quantity` |
| `category` | - | `content_category` | - | - |
| `brand` | - | `brand` | - | - |

LinkedIn takes no product data. Product names, categories and brands are sent as plain text, so leave them out where they would reveal something sensitive about the buyer. `->item(new Item(...))` adds a single product. The conversion's value is never worked out from its items, so set it with `value()`.

### Extra fields

Meta and TikTok take other fields as well. Give them to both, or to one:

```php
$conversion
    ->properties(['coupon' => 'TERM1'])
    ->properties(['content_type' => 'product_group'], for: 'meta');
```

### Choosing where it goes

```php
Conversions::send($conversion);                             // every platform that can take it
Conversions::only('meta', 'tiktok')->send($conversion);
Conversions::except('linkedin')->send($conversion);
Conversions::attributed()->send($conversion);               // only the platform whose ad was clicked
```

A platform is left out when:

| Reason | Applies to |
| ------ | ---------- |
| It has no credentials configured | All |
| The event is set to `false` for it in the `events` config | All |
| The event has no ID in the `events` config | Google Ads, LinkedIn |
| The event is a custom one with no ID in the `events` config | Google Ads, LinkedIn |
| The conversion has no `gclid`, `gbraid` or `wbraid`, and no email or phone number | Google Ads |
| The conversion has neither an email nor a `li_fat_id` | LinkedIn |
| It is a website conversion with no page URL | OpenAI Ads |
| It is an app conversion | TikTok |
| It happened too long ago: 7 days for Meta and OpenAI Ads, 90 for LinkedIn | Meta, OpenAI Ads, LinkedIn |
| The user agent is a bot | All |

A tracking mistake does not throw into your app. If you name a platform in `only()` that is missing from the config or has no credentials, or no platform is set up at all, the conversion goes to the platforms that can take it and a warning is logged.

`attributed()` narrows the send to platforms the click IDs point at. Meta adds `fbclid` to organic clicks as well as paid ones, so a Meta click ID does not prove the visit came from an ad.

### Knowing where it went

`send()` returns the plan it followed, and `plan()` returns the same thing without sending.

```php
$plan = Conversions::plan($conversion);

$plan->platforms;                 // ['meta', 'tiktok']
$plan->skipped;                   // ['google' => 'Google Ads only accepts a conversion that carries a gclid, gbraid or wbraid.', ...]
$plan->sendsTo('meta');           // true
$plan->reasonSkipped('google');
```

### Converting later

A conversion that happens after the visit, such as a sales call that was held, has no request to read. Store the click IDs with the record when it is created and hand them back when the conversion happens:

```php
use Wearepixel\Conversions\ClickIds;

$lead->update(['click_ids' => ClickIds::fromRequest($request)->toArray()]);

Conversions::send(
    Conversion::make('held_call')
        ->source(Source::PhoneCall)
        ->person(new Person(email: $lead->email))
        ->clickIds(ClickIds::fromArray($lead->click_ids))
);
```

### Queue and events

Each platform is sent on its own encrypted queued job, so the app needs a queue worker running. A rejected payload fails at once; a rate limit or server error is retried. Set `CONVERSIONS_QUEUE=false` to send during the request instead, where a failure is reported and never thrown.

Listen for `ConversionSent`, `ConversionSkipped` and `ConversionFailed` in `Wearepixel\Conversions\Events` to log or alert.

### Privacy

- The events above carry the conversion with the person's unhashed details. A queued listener, or a tool that records events, will store them in plain text.
- `fromRequest()` sends the page URL without its query string. If the path itself holds a token, such as a password reset link, set the URL yourself with `->url()`.
- Credentials are stripped from error messages before they are reported.

### Adding a platform

```php
Conversions::extend('pinterest', fn (string $name, array $config, array $events) => new PinterestPlatform($name, $config, $events));
```

Implement `Wearepixel\Conversions\Contracts\Platform`, or extend `Wearepixel\Conversions\Platforms\AbstractPlatform`, then add a `pinterest` entry under `platforms` in the config.

## Testing your app

```php
$conversions = Conversions::fake();

$this->post('/checkout', [...]);

$conversions->assertSent(Event::Purchase, fn (Conversion $conversion) => $conversion->orderId === '1001');
$conversions->assertSentTo('meta', Event::Purchase);
$conversions->assertNotSentTo('google', Event::Purchase);
$conversions->assertNothingSent();
```

The fake plans each conversion as the real thing would and sends nothing.

## Testing

```bash
composer test
```

## Credits

Built and maintained by [Pixel](https://wearepixel.com.au), a Laravel agency in Brisbane, Australia.

## License

MIT
