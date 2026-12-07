<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_KEY'),
        // Only needed if the key is restricted by website (HTTP referrer) rather than server IP:
        // our calls come from the server, which otherwise sends no Referer. e.g. https://salfordle.co.uk/
        'referer' => env('GOOGLE_MAPS_REFERER') ?: null,

        // The endgame map runs in the browser, so its key is public. Keep it a separate key,
        // restricted by website and to the Maps JavaScript API only: never the key above,
        // which would let anyone fetch Street View images around our daily cap.
        'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY') ?: null,
        // Advanced markers need a Map ID (free, from Google Maps Platform > Map management).
        'map_id' => env('GOOGLE_MAPS_MAP_ID') ?: null,
    ],

];
