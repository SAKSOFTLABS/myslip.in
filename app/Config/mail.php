<?php
/**
 * MYSLIP.IN — Mail Configuration
 */

return [
    'driver' => env('MAIL_MAILER', 'smtp'),
    'host' => env('MAIL_HOST', 'smtp.stackmail.com'),
    'port' => (int)env('MAIL_PORT', 465),
    'encryption' => env('MAIL_ENCRYPTION', 'ssl'), // 'ssl' or 'tls'
    'username' => env('MAIL_USERNAME', 'support@myslip.in'),
    'password' => env('MAIL_PASSWORD', 'Myslip@321'),
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'support@myslip.in'),
        'name' => env('MAIL_FROM_NAME', 'MYSLIP'),
    ],
    'timeout' => (int)env('MAIL_TIMEOUT', 15),
];
