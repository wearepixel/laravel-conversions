<?php

declare(strict_types=1);

return [

    'enabled' => env('CONVERSIONS_ENABLED', true),

    'queue' => [
        'enabled' => env('CONVERSIONS_QUEUE', true),
        'connection' => env('CONVERSIONS_QUEUE_CONNECTION'),
        'name' => env('CONVERSIONS_QUEUE_NAME'),
    ],

    'ignore_bots' => true,

    /*
    | The calling code, such as 61 for Australia, given to a phone number
    | written the local way (0412 345 678). The platforms can only match a
    | number that carries its country code, so without this a local number
    | is hashed as it stands and will not match anyone.
    */
    'phone_country_code' => env('CONVERSIONS_PHONE_COUNTRY_CODE'),

    'cookie' => [
        'name' => 'conversions_click_ids',
        'days' => 90,
    ],

    /*
    | A platform with missing credentials is skipped, so leaving a platform's
    | environment variables unset is how you turn it off.
    */
    'platforms' => [

        'meta' => [
            'driver' => 'meta',
            'pixel_id' => env('META_PIXEL_ID'),
            'access_token' => env('META_ACCESS_TOKEN'),
            'test_event_code' => env('META_TEST_EVENT_CODE'),
            'api_version' => env('META_API_VERSION', 'v27.0'),
        ],

        'tiktok' => [
            'driver' => 'tiktok',
            'pixel_id' => env('TIKTOK_PIXEL_ID'),
            'access_token' => env('TIKTOK_ACCESS_TOKEN'),
            'test_event_code' => env('TIKTOK_TEST_EVENT_CODE'),
        ],

        'google' => [
            'driver' => 'google',
            'customer_id' => env('GOOGLE_ADS_CUSTOMER_ID'),
            'login_customer_id' => env('GOOGLE_ADS_LOGIN_CUSTOMER_ID'),
            'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
            'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
            'refresh_token' => env('GOOGLE_ADS_REFRESH_TOKEN'),
        ],

        'linkedin' => [
            'driver' => 'linkedin',
            'access_token' => env('LINKEDIN_ACCESS_TOKEN'),
            'api_version' => env('LINKEDIN_API_VERSION', '202611'),
        ],

        'openai' => [
            'driver' => 'openai',
            'pixel_id' => env('OPENAI_ADS_PIXEL_ID'),
            'api_key' => env('OPENAI_ADS_API_KEY'),
        ],

    ],

    /*
    | Where each event goes. Keyed by event name, then platform name.
    |
    | Google Ads and LinkedIn have no standard events: each conversion is an
    | ID created in your ad account, so an event only reaches them once its ID
    | is listed here. Meta, TikTok and OpenAI Ads know the standard events
    | already; give a string to rename one, or false to never send it there.
    */
    'events' => [

        'purchase' => [
            'google' => env('GOOGLE_ADS_PURCHASE_ACTION_ID'),
            'linkedin' => env('LINKEDIN_PURCHASE_CONVERSION_ID'),
        ],

        'lead' => [
            'google' => env('GOOGLE_ADS_LEAD_ACTION_ID'),
            'linkedin' => env('LINKEDIN_LEAD_CONVERSION_ID'),
        ],

    ],

];
