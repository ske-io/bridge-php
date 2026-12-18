<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Ske\Bridge\Laravel\SkeServiceProvider;
use Ske\Bridge\Runtime\Environment;

// Loaded through Composer's autoload.files, so this runs when the application
// requires vendor/autoload.php: before bootstrap/app.php, before the container,
// before PackageManifest discovers a single provider.

// Composer loads this file in every application that requires the package, so
// it does nothing unless the application is a Laravel application.
if (! class_exists(Application::class)) {
    return;
}

if (! SkeServiceProvider::runningOnPlatform()) {
    return;
}

// $_ENV must be populated on every request: php-fpm gives each request fresh
// superglobals, so a value copied on the previous request is gone.
Environment::publish();

// Stripping .env only matters on cold start — the file is already gone after
// the first request. A static flag skips the redundant filesystem check.
static $skeColdStartDone = false;

if (! $skeColdStartDone) {
    Environment::stripDotenv();
    $skeColdStartDone = true;
}
