<?php

declare(strict_types=1);

namespace Wearepixel\Conversions\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Wearepixel\Conversions\ClickIds;

/**
 * Keeps the ad click IDs a visitor arrived with in a first-party cookie, so a
 * conversion on a later page or a later day still carries them.
 */
final class CaptureClickIds
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $name = (string) config('conversions.cookie.name');
        $clickIds = ClickIds::fromRequest($request);
        $encoded = (string) json_encode($clickIds);

        if (! $clickIds->isEmpty() && $request->cookie($name) !== $encoded) {
            $response->headers->setCookie(cookie(
                name: $name,
                value: $encoded,
                minutes: (int) config('conversions.cookie.days') * 24 * 60,
                sameSite: 'lax',
            ));
        }

        return $response;
    }
}
