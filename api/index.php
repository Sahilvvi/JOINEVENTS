<?php

// Vercel serverless entry point for Laravel

define('LARAVEL_START', microtime(true));

// Set the base path
$basePath = dirname(__DIR__);

// Ensure storage directories exist in /tmp for serverless
$storagePath = '/tmp/storage';
$dirs = [
    "$storagePath/app/public",
    "$storagePath/framework/cache/data",
    "$storagePath/framework/sessions",
    "$storagePath/framework/views",
    "$storagePath/framework/testing",
    "$storagePath/logs",
];

foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Create installed flag for Vercel deployment
if (!file_exists("$storagePath/installed")) {
    touch("$storagePath/installed");
}

// If no DB_HOST is set (no remote MySQL configured), fall back to SQLite in /tmp
$needsMigration = false;
if (empty($_ENV['DB_HOST']) && empty(getenv('DB_HOST'))) {
    $sqlitePath = '/tmp/database.sqlite';
    if (!file_exists($sqlitePath)) {
        touch($sqlitePath);
        $needsMigration = true;
    }
    $_ENV['DB_CONNECTION'] = 'sqlite';
    $_ENV['DB_DATABASE'] = $sqlitePath;
    putenv('DB_CONNECTION=sqlite');
    putenv("DB_DATABASE=$sqlitePath");
}

// Register the Composer autoloader
require $basePath . '/app/Helper/helpers.php';
require $basePath . '/vendor/autoload.php';

// Bootstrap Laravel
$app = require_once $basePath . '/bootstrap/app.php';

// Override storage path to use /tmp
$app->useStoragePath($storagePath);

// Run migrations on cold start for SQLite
if ($needsMigration) {
    try {
        $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
        $kernel->call('migrate', ['--force' => true]);
    } catch (\Throwable $e) {
        // Log migration error but continue - app may partially work
        error_log('Migration error: ' . $e->getMessage());
    }

    // Run essential seeders for basic functionality
    try {
        $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
        $kernel->call('db:seed', ['--force' => true]);
    } catch (\Throwable $e) {
        // Seeders may fail on SQLite due to MySQL-specific syntax, that's OK
        error_log('Seeder error: ' . $e->getMessage());
    }
}

// Handle the request
$app->handleRequest(
    \Illuminate\Http\Request::capture()
);
