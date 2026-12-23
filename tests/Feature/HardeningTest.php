<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Wearepixel\Conversions\ClickIds;
use Wearepixel\Conversions\Conversion;
use Wearepixel\Conversions\Events\ConversionFailed;
use Wearepixel\Conversions\Facades\Conversions;
use Wearepixel\Conversions\Http\Middleware\CaptureClickIds;
use Wearepixel\Conversions\Person;

it('keeps a platform secret out of the failure when the platform echoes it back', function () {
    Http::fake([META_URL => Http::response(['error' => ['message' => 'Malformed access token meta-token']], 400)]);
    EventFacade::fake([ConversionFailed::class]);

    Conversions::only('meta')->send(purchase());

    EventFacade::assertDispatched(ConversionFailed::class, function (ConversionFailed $event) {
        return ! str_contains($event->exception->getMessage(), 'meta-token')
            && ! str_contains($event->exception->body, 'meta-token')
            && str_contains($event->exception->getMessage(), 'Malformed access token');
    });
});

it('drops a click ID too long to be real', function () {
    $clickIds = ClickIds::fromArray(['gclid' => str_repeat('a', 513), 'ttclid' => str_repeat('a', 512)]);

    expect($clickIds->toArray())->toBe(['ttclid' => str_repeat('a', 512)]);
});

it('sets no cookie when a crafted link would make it oversized', function () {
    Route::middleware(['web', CaptureClickIds::class])->get('/landing', fn () => 'ok');

    $long = str_repeat('a', 512);

    $this->get("/landing?gclid={$long}&gbraid={$long}&wbraid={$long}&ttclid={$long}&li_fat_id={$long}&oppref={$long}")
        ->assertOk()
        ->assertCookieMissing('conversions_click_ids');
});

it('ignores cookies and query values sent as arrays', function () {
    Route::middleware(['web', CaptureClickIds::class])->get('/landing', fn () => 'ok');

    $this->withUnencryptedCookies(['_fbp' => ['x'], '_gcl_aw' => ['x'], 'conversions_click_ids' => ['x']])
        ->get('/landing?gclid[]=1&ttclid=t-1')
        ->assertOk()
        ->assertCookie('conversions_click_ids');
});

it('does not let a failure on a sync queue connection reach the visitor', function () {
    config(['conversions.queue.enabled' => true, 'conversions.queue.connection' => 'sync']);
    Http::fake([META_URL => Http::response(status: 503)]);
    EventFacade::fake([ConversionFailed::class]);

    $plan = Conversions::only('meta')->send(purchase());

    expect($plan->platforms)->toBe(['meta']);
    EventFacade::assertDispatched(ConversionFailed::class);
});

it('does not hash blank identifiers', function () {
    fakePlatforms();

    Conversions::only('meta')->send(
        Conversion::purchase()->person(new Person(email: '  ', phone: 'n/a', firstName: '', ipAddress: '203.0.113.9'))
    );

    Http::assertSent(function (ClientRequest $request) {
        $user = $request['data'][0]['user_data'];

        return ! isset($user['em']) && ! isset($user['ph']) && ! isset($user['fn']) && $user['client_ip_address'] === '203.0.113.9';
    });
});

it('encodes the configured Meta identifiers into the URL', function () {
    config(['conversions.platforms.meta.pixel_id' => '111/../222?x=1']);
    fakePlatforms();

    Conversions::only('meta')->send(purchase());

    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://graph.facebook.com/v21.0/111%2F..%2F222%3Fx%3D1/events');
});

it('strips a username and password from the page URL', function (string $url, string $expected) {
    expect(Conversion::purchase()->url($url)->url)->toBe($expected);
})->with([
    ['https://user:secret@shop.test/a?b=c@d', 'https://shop.test/a?b=c@d'],
    ['https://user@shop.test', 'https://shop.test'],
    ['https://user:p@ss@shop.test/a', 'https://shop.test/a'],
    ['https://shop.test/@jane', 'https://shop.test/@jane'],
]);

it('strips a username and password from the page a Livewire request came from', function () {
    $request = Request::create('/livewire/update', 'POST', server: ['HTTP_X_LIVEWIRE' => 'true', 'HTTP_REFERER' => 'https://user:secret@shop.test/checkout?step=2']);

    expect(Conversion::purchase()->fromRequest($request)->url)->toBe('https://shop.test/checkout');
});
