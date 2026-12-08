<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
        // Ghana local collections (MoMo + local cards). International card rates are higher.
        'local_percent' => env('PAYSTACK_LOCAL_PERCENT', 1.95),
        'local_flat' => env('PAYSTACK_LOCAL_FLAT', 0),
        'international_percent' => env('PAYSTACK_INTERNATIONAL_PERCENT', 3.9),
        'international_flat' => env('PAYSTACK_INTERNATIONAL_FLAT', 0.20),
    ],

    'flutterwave' => [
        'public_key' => env('FLW_PUBLIC_KEY', env('FLUTTERWAVE_PUBLIC_KEY')),
        'secret_key' => env('FLW_SECRET_KEY', env('FLUTTERWAVE_SECRET_KEY')),
        'webhook_hash' => env('FLW_SECRET_HASH', env('FLUTTERWAVE_SECRET_HASH', env('FLW_WEBHOOK_HASH'))),
    ],

    'junipay' => [
        'client_id' => env('JUNIPAY_CLIENT_ID'),
        'private_key' => env('JUNIPAY_PRIVATE_KEY'),
        'sandbox' => (bool) env('JUNIPAY_SANDBOX', false),
        'momo_settle_minutes' => (int) env('JUNIPAY_MOMO_SETTLE_MINUTES', 10),
    ],

    'frpgh' => [
        'sync_url' => env('FRPGH_SYNC_URL'), // e.g. https://frpgh.com/api/sync-gsm.php
        'sync_secret' => env('FRPGH_SYNC_SECRET'),
        // Admin API on frpgh.com, called by the FRPGH section of this admin (web + admin app).
        'admin_url' => env('FRPGH_ADMIN_URL'), // e.g. https://frpgh.com/api/admin/index.php
        'admin_secret' => env('FRPGH_ADMIN_SECRET'), // same value as FRP_ADMIN_API_SECRET on frpgh.com (32+ chars)
        'auto_sync' => (bool) env('FRPGH_AUTO_SYNC', true),
    ],

    // RMB Wallet (rmb-wallet.net) admin API, used by the RMB Wallet section of the admin app.
    'rmbwallet' => [
        'admin_url' => env('RMB_WALLET_ADMIN_URL'), // e.g. https://rmb-wallet.net/api/admin/index.php
        'admin_secret' => env('RMB_WALLET_ADMIN_SECRET'), // same value as RMB_ADMIN_API_SECRET in rmb-wallet api/admin/config.php
    ],

    'korapay' => [
        'public_key' => env('KORAPAY_PUBLIC_KEY'),
        'secret_key' => env('KORAPAY_SECRET_KEY'),
    ],

    'analytics' => [
        'ga4_measurement_id' => env('GA4_MEASUREMENT_ID'),
        'meta_pixel_id' => env('META_PIXEL_ID'),
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'formula_dc'),
        'formula_dc_api_key' => env('FORMULA_DC_API_KEY'),
        'formula_dc_sender' => env('FORMULA_DC_SENDER', 'Cityshop'),
        'formula_dc_base_url' => env('FORMULA_DC_BASE_URL', 'https://api.formula-dc.com/api/v1/external'),
        'formula_dc_test_mode' => env('FORMULA_DC_TEST_MODE', false),
        'txtconnect_api_key' => env('TXTCONNECT_API_KEY'),
        'txtconnect_sender' => env('TXTCONNECT_SENDER', 'CityShop'),
        'txtconnect_base_url' => env('TXTCONNECT_BASE_URL', 'https://api.txtconnect.net/dev/api'),
        'hubtel_client_id' => env('HUBTEL_CLIENT_ID'),
        'hubtel_client_secret' => env('HUBTEL_CLIENT_SECRET'),
        'hubtel_sender' => env('HUBTEL_SENDER', 'CityShop'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'vision_model' => env('OPENAI_VISION_MODEL', 'gpt-4o-mini'),
    ],

    'fcm' => [
        // Legacy FCM server key from Firebase Console → Project settings → Cloud Messaging.
        // Leave blank to skip OS push (in-app notifications still work).
        'server_key' => env('FCM_SERVER_KEY'),
    ],

    'livestream' => [
        // Off until Go Live is reliable. Flip to true to bring seller/buyer live back.
        'enabled' => env('LIVESTREAM_ENABLED', false),
        // meet.jit.si requires Google/GitHub for the host and shows a lobby to shoppers.
        // meet.ffmuc.net blocks third-party iframes. jitsi.riot.im allows anonymous embeds.
        'jitsi_domain' => env('JITSI_DOMAIN', 'jitsi.riot.im'),
    ],

    'webrtc' => [
        // STUN alone cannot traverse the carrier-grade NAT used by most Ghanaian
        // mobile networks, so a TURN relay is required for calls between two
        // phones on mobile data.
        'stun_urls' => env('WEBRTC_STUN_URLS', 'stun:stun.l.google.com:19302,stun:stun1.l.google.com:19302'),
        'turn_urls' => env('WEBRTC_TURN_URLS'),
        'turn_username' => env('WEBRTC_TURN_USERNAME'),
        'turn_password' => env('WEBRTC_TURN_PASSWORD'),
    ],

    // Optional absolute path when ffmpeg/ffprobe are not on PATH (DirectAdmin: ~/bin/ffmpeg).
    'ffmpeg_path' => env('FFMPEG_PATH'),
    'ffprobe_path' => env('FFPROBE_PATH'),

];
