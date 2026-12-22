<?php

declare(strict_types=1);

use Ske\Bridge\Runtime\Environment;

/**
 * Runs a test with a clean slate for one variable in all three sources, and
 * restores whatever was there afterwards.
 */
function withSkeEnvVariable(string $key, Closure $callback): void
{
    $originalEnv = $_ENV;
    $originalServer = $_SERVER;
    $originalProcess = getenv($key);

    unset($_ENV[$key], $_SERVER[$key]);
    putenv($key);

    try {
        $callback();
    } finally {
        $_ENV = $originalEnv;
        $_SERVER = $originalServer;
        is_string($originalProcess) ? putenv("{$key}={$originalProcess}") : putenv($key);
    }
}

it('reads a variable from $_SERVER, where php-fpm puts the environment', function () {
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        $_SERVER['SKE_TEST_VAR'] = 'from-server';

        expect(Environment::get('SKE_TEST_VAR'))->toBe('from-server');
    });
});

it('reads a variable from $_ENV', function () {
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        $_ENV['SKE_TEST_VAR'] = 'from-env';

        expect(Environment::get('SKE_TEST_VAR'))->toBe('from-env');
    });
});

it('falls back to the process environment when neither superglobal carries it', function () {
    // A variable set with putenv() after PHP started is in the process
    // environment alone, and so is any variable when variables_order leaves
    // out "E" and "S".
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        putenv('SKE_TEST_VAR=from-process');

        expect(Environment::get('SKE_TEST_VAR'))->toBe('from-process');
    });
});

it('returns null for a variable that is not set anywhere', function () {
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        expect(Environment::get('SKE_TEST_VAR'))->toBeNull();
    });
});

it('treats an empty value as unset', function () {
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        $_SERVER['SKE_TEST_VAR'] = '';

        expect(Environment::get('SKE_TEST_VAR'))->toBeNull();
    });
});

it('prefers $_SERVER over $_ENV and the process environment', function () {
    withSkeEnvVariable('SKE_TEST_VAR', function () {
        putenv('SKE_TEST_VAR=from-process');
        $_ENV['SKE_TEST_VAR'] = 'from-env';
        $_SERVER['SKE_TEST_VAR'] = 'from-server';

        expect(Environment::get('SKE_TEST_VAR'))->toBe('from-server');
    });
});
