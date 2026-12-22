<?php

declare(strict_types=1);

namespace Ske\Bridge\Runtime;

/**
 * Reads the process environment without the framework.
 *
 * Which of the three sources carries a variable depends on the SAPI and on
 * php.ini:
 *
 * - `$_SERVER` holds the environment when `variables_order` contains "S", and
 *   under php-fpm the request's own values too.
 * - `$_ENV` holds it only when `variables_order` contains "E", which PHP's
 *   production php.ini leaves out.
 * - `getenv()` reads the real process environment, and any variable set with
 *   `putenv()`.
 *
 * Reading all three finds a variable whichever entry point is running.
 */
final class Environment
{
    /**
     * One variable, or null when it is unset or empty.
     *
     * An empty value is treated as absent: an unset Lambda environment
     * variable and one set to "" mean the same thing to a deployment.
     */
    public static function get(string $key): ?string
    {
        foreach ([$_SERVER, $_ENV] as $source) {
            if (isset($source[$key]) && is_scalar($source[$key]) && (string) $source[$key] !== '') {
                return (string) $source[$key];
            }
        }

        $value = getenv($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
