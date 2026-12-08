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

    'wmi_receipt_ocr'=>['binary'=>env('WMI_RECEIPT_OCR_BINARY','tesseract'),'language'=>env('WMI_RECEIPT_OCR_LANGUAGE','eng'),'python'=>env('WMI_RECEIPT_FACE_PYTHON','python3')],

    'public_qr_base_url' => env('PUBLIC_QR_BASE_URL', env('APP_URL', 'http://localhost')),
    'document_verification_base_url' => env('DOCUMENT_VERIFICATION_BASE_URL'),
    'verification_url' => env('VERIFICATION_URL'),

];
