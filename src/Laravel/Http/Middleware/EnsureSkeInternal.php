<?php

declare(strict_types=1);

namespace Ske\Bridge\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Ske\Bridge\Runtime\Environment;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Refuses anything reaching the platform's own routes from outside.
 *
 * The container's entry process already answers 404 for these paths and strips
 * the marking header from inbound traffic, so this is the second of two locks
 * rather than the only one. It exists because the first one lives in a
 * different process: if the application is ever fronted by something else,
 * this still holds.
 *
 * The marking header alone is a fixed value anyone can send, so a request must
 * also carry `X-Ske-Internal-Token` equal to SKE_INTERNAL_TOKEN, a random token
 * the entry process generates when the instance starts and hands to the
 * application through its environment. An application copied to another host
 * along with its settings has no entry process to set the token, so without a
 * token every request is refused.
 *
 * The token is read from the process environment on each request, never from
 * config: a config cached at build time would hold no token at all.
 *
 * A missing or wrong header is answered as though the route did not exist,
 * which is what the entry process does too — telling a caller that these paths
 * are here and merely forbidden is more than they need to know.
 */
final class EnsureSkeInternal
{
    public const HEADER = 'X-Ske-Internal';

    public const TOKEN_HEADER = 'X-Ske-Internal-Token';

    public const TOKEN_ENV = 'SKE_INTERNAL_TOKEN';

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::allows($request)) {
            // Thrown rather than abort()'d: the helper resolves the application
            // from the container, which would make this reachable only from a
            // booted app. The framework's handler renders this identically.
            throw new NotFoundHttpException;
        }

        return $next($request);
    }

    private static function allows(Request $request): bool
    {
        // Environment::get() treats an empty value as unset, which matters:
        // hash_equals('', '') is true, so an empty token would let an empty
        // header through.
        $token = Environment::get(self::TOKEN_ENV);

        if ($token === null) {
            return false;
        }

        $marker = $request->headers->get(self::HEADER);
        $sent = $request->headers->get(self::TOKEN_HEADER);

        return is_string($marker) && hash_equals('true', $marker)
            && is_string($sent) && hash_equals($token, $sent);
    }
}
