<?php
/**
 * CLI Runner for MYSLIP.IN Dynamic UPI QR Subscription Payment Migration
 * Usage: php database/migrations/run_upi_subscription_migration.php
 */
define('BASE_PATH', dirname(__DIR__, 2));

$envFile = BASE_PATH . DIRECTORY_SEPARATOR . '.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        @putenv("{$k}={$v}");
        $_ENV[$k] = $v;
    }
}

require_once BASE_PATH . '/app/Config/constants.php';
require_once BASE_PATH . '/app/Helpers/functions.php';
require_once BASE_PATH . '/app/Core/Database.php';
require_once BASE_PATH . '/app/Services/UpiSubscriptionMigrationService.php';

try {
    $logs = \App\Services\UpiSubscriptionMigrationService::run();
    echo "=== UPI Subscription Migration Completed Successfully ===\n";
    foreach ($logs as $line) {
        echo " - {$line}\n";
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
