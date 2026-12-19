<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\ServiceProvider;

final class ConversionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/conversions.php', 'conversions');

        $this->app->singleton(ConversionsManager::class, fn ($app) => new ConversionsManager($app['config'], $app['events']));
    }

    public function boot(): void
    {
        // The ad platforms' browser scripts write these cookies in plain text, and Laravel discards a cookie it cannot decrypt.
        EncryptCookies::except([...array_keys(ClickIds::PLATFORM_COOKIES), '_gcl_aw']);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/conversions.php' => config_path('conversions.php'),
            ], 'conversions-config');
        }
    }
}
