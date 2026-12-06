<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Ske\Bridge\Laravel\Http\Middleware\EnsureSkeInternal;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

const INTERNAL_TOKEN = 'c2tlLWludGVybmFsLXRva2Vu';

/**
 * Runs the middleware with SKE_INTERNAL_TOKEN set to $token in $_SERVER, or in
 * the process environment only when $processOnly, or set nowhere when null,
 * restoring the real environment afterwards.
 */
function guard(Request $request, ?string $token = INTERNAL_TOKEN, bool $processOnly = false): Response
{
    $key = EnsureSkeInternal::TOKEN_ENV;
    $server = $_SERVER;
    $env = $_ENV;
    $process = getenv($key);

    unset($_SERVER[$key], $_ENV[$key]);
    putenv($key);

    if ($token !== null) {
        $processOnly ? putenv("{$key}={$token}") : $_SERVER[$key] = $token;
    }

    try {
        return (new EnsureSkeInternal)->handle(
            $request,
            fn (): Response => new Response('reached', 200),
        );
    } finally {
        $_SERVER = $server;
        $_ENV = $env;
        is_string($process) ? putenv("{$key}={$process}") : putenv($key);
    }
}

function internalRequest(?string $marker = 'true', ?string $token = INTERNAL_TOKEN): Request
{
    $request = Request::create('/__ske/queue', 'POST');

    if ($marker !== null) {
        $request->headers->set(EnsureSkeInternal::HEADER, $marker);
    }

    if ($token !== null) {
        $request->headers->set(EnsureSkeInternal::TOKEN_HEADER, $token);
    }

    return $request;
}

it('lets a request carrying the marking header and the instance token through', function () {
    expect(guard(internalRequest())->getContent())->toBe('reached');
});

it('reads the token from the process environment at request time', function () {
    // A worker started by the container's entry process may see the token only
    // through getenv(), and a config cached at build time would hold none.
    expect(guard(internalRequest(), processOnly: true)->getContent())->toBe('reached');
});

it('answers 404 rather than 403 for a wrong marking header', function (?string $header) {
    // Telling a caller these routes exist and are merely forbidden is more than
    // they need to know; the container's entry process answers the same way.
    expect(fn () => guard(internalRequest(marker: $header)))
        ->toThrow(NotFoundHttpException::class);
})->with([
    'absent' => null,
    'empty' => '',
    'false' => 'false',
    'wrong case' => 'TRUE',
    'near miss' => 'true ',
    'prefix' => 'true-ish',
]);

it('answers 404 when the token header does not match', function (?string $token) {
    expect(fn () => guard(internalRequest(token: $token)))
        ->toThrow(NotFoundHttpException::class);
})->with([
    'absent' => null,
    'empty' => '',
    'wrong' => 'not-the-token',
    'prefix' => substr(INTERNAL_TOKEN, 0, -1),
    'suffixed' => INTERNAL_TOKEN.'x',
]);

it('answers 404 whatever the request carries when the instance has no token', function (?string $token) {
    // Off the platform nothing sets the token, so the marking header alone,
    // which anyone can send, must never be enough.
    expect(fn () => guard(internalRequest(token: $token), token: null))
        ->toThrow(NotFoundHttpException::class);
})->with([
    'header absent' => null,
    'header empty' => '',
    'header set' => INTERNAL_TOKEN,
]);

it('answers 404 when the instance token is empty', function (?string $token, bool $processOnly) {
    // hash_equals('', '') is true, so an empty token must count as no token.
    expect(fn () => guard(internalRequest(token: $token), token: '', processOnly: $processOnly))
        ->toThrow(NotFoundHttpException::class);
})->with([
    'header absent' => null,
    'header empty' => '',
    'header set' => INTERNAL_TOKEN,
])->with([
    'in $_SERVER' => false,
    'in the process environment' => true,
]);

it('refuses a request with no token even when the platform variables are set', function () {
    $server = $_SERVER;
    $_SERVER['SKE_PROJECT_TYPE'] = 'laravel';
    $_SERVER['SKE_ENVIRONMENT'] = 'production';

    try {
        expect(fn () => guard(internalRequest(token: ''), token: null))
            ->toThrow(NotFoundHttpException::class);
    } finally {
        $_SERVER = $server;
    }
});
