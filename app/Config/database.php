<?php
/**
 * MYSLIP.IN — Database Configuration
 */

return [
    'driver' => 'mysql',
    'host' => env('DB_HOST', 'localhost'),
    'port' => (int)env('DB_PORT', 3306),
    'database' => env('DB_DATABASE', 'myslip_db'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => (string)env('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:30'"
    ]
];
