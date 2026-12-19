<?php

declare(strict_types=1);

namespace Tests;

use Orchestra\Testbench\TestCase as BaseTestCase;
use Wearepixel\Conversions\ConversionsServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [ConversionsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('conversions.queue.enabled', false);

        $app['config']->set('conversions.platforms', [
            'meta' => ['driver' => 'meta', 'pixel_id' => '111', 'access_token' => 'meta-token', 'api_version' => 'v21.0'],
            'tiktok' => ['driver' => 'tiktok', 'pixel_id' => '222', 'access_token' => 'tiktok-token'],
            'google' => [
                'driver' => 'google',
                'customer_id' => '123-456-7890',
                'client_id' => 'client',
                'client_secret' => 'secret',
                'refresh_token' => 'refresh',
            ],
            'linkedin' => ['driver' => 'linkedin', 'access_token' => 'linkedin-token', 'api_version' => '202606'],
            'openai' => ['driver' => 'openai', 'pixel_id' => '333', 'api_key' => 'openai-key'],
        ]);

        $app['config']->set('conversions.events', [
            'purchase' => ['google' => '9001', 'linkedin' => '8001'],
        ]);
    }
}
