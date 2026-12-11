<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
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

    /*
    |--------------------------------------------------------------------------
    | Legacy system integration
    |--------------------------------------------------------------------------
    |
    | Read-only API consumed by the existing financial and dormitory systems.
    | Keep the key out of source control; rotate it via the secret manager.
    |
    */

    'integration' => [
        'key' => env('INTEGRATION_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Kemendikdasmen master data (PPDB target school picker)
    |--------------------------------------------------------------------------
    |
    | Public, read-only JSON APIs behind data.kemendikdasmen.go.id and
    | sekolah.data.kemendikdasmen.go.id. Override them only if the portal moves.
    |
    */

    'kemendikdasmen' => [
        'data_portal' => env('KEMENDIKDASMEN_DATA_PORTAL', 'https://api.data.belajar.id/data-portal-backend/v2'),
        'sekolah_kita' => env('KEMENDIKDASMEN_SEKOLAH_KITA', 'https://sekolah.data.kemendikdasmen.go.id/v1/sekolah-service'),
    ],

];
