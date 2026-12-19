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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Google Drive DICOM viewing: an API key (Drive API enabled, restricted to this site) lets OHIF read
    // files that are shared as "anyone with the link". Leave empty when only Amazon S3 is used.
    // Scan files kept on the hosting server, or on the clinic's own file server (see onprem-gateway/).
    'scan_files' => [
        'root' => env('SCAN_FILES_PATH', storage_path('app/scan-files')),
        // the one top folder every storage (hosting/clinic server, file server, S3, Google Drive) keeps request folders in
        'folder' => env('SCAN_FILES_FOLDER', 'Gamma-Dental'),
        'onprem_url' => env('ONPREM_URL'),
        'onprem_secret' => env('ONPREM_SECRET'),
    ],

    'google_drive' => [
        'api_key' => env('GOOGLE_DRIVE_API_KEY'),
        // browser sign-in and the folder uploads go to (also editable under Admin > Integrations)
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
    ],

    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'template' => env('WHATSAPP_TEMPLATE'),
        'language' => env('WHATSAPP_LANGUAGE', 'en'),
    ],

    'sms' => [
        'provider' => env('SMS_PROVIDER'),
        'twilio_sid' => env('TWILIO_SID'),
        'twilio_token' => env('TWILIO_TOKEN'),
        'twilio_from' => env('TWILIO_FROM'),
        'http_url' => env('SMS_HTTP_URL'),
        'http_auth' => env('SMS_HTTP_AUTH'),
    ],

];
