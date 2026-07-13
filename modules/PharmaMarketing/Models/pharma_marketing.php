<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MobiShastra SMS Gateway Credentials
    |--------------------------------------------------------------------------
    */
    'mobishastra' => [
        'user'      => env('MOBISHASTRA_USER'),
        'password'  => env('MOBISHASTRA_PASSWORD'),
        'sender_id' => env('MOBISHASTRA_SENDER_ID', 'BARIKI'),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS Defaults
    |--------------------------------------------------------------------------
    | These values are used as fallbacks when the product update record does
    | not supply its own contact_phone or app_link.
    |
    | PHARMA_SMS_CONTACT_PHONE — the pharmacy's contact number shown in every SMS
    | PHARMA_SMS_APP_LINK      — the customer app download / deep-link URL
    */
    'sms' => [
        'contact_phone' => env('PHARMA_SMS_CONTACT_PHONE', '0768931029'),
        'app_link'      => env('PHARMA_SMS_APP_LINK', 'https://play.google.com/store/apps/details?id=com.barikipharmacy.lite'),
    ],

];