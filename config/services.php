
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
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

    /*
    |--------------------------------------------------------------------------
    | Groq - Chatbot
    |--------------------------------------------------------------------------
    */

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'llama-3.1-8b-instant'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudinary - Almacenamiento de imágenes
    |--------------------------------------------------------------------------
    */

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'url' => env('CLOUDINARY_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ART CRAFT - Pagos de demostración
    |--------------------------------------------------------------------------
    */

    'artcraft_demo' => [
        'key' => env('ARTCRAFT_DEMO_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ART CRAFT - API de productos
    |--------------------------------------------------------------------------
    */

    'artcraft' => [
        'api_url' => env('ARTCRAFT_API_URL'),
        'api_token' => env('ARTCRAFT_API_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ART CRAFT - API administrativa
    |--------------------------------------------------------------------------
    */

    'admin_api' => [
        'token' => env('ADMIN_API_TOKEN'),
    ],
'brevo' => [
    'api_key' => env('BREVO_API_KEY'),
    'sender_email' => env('BREVO_SENDER_EMAIL'),
    'sender_name' => env('BREVO_SENDER_NAME', 'ART CRAFT'),
    'url' => env('BREVO_API_URL', 'https://api.brevo.com/v3'),
],


];
