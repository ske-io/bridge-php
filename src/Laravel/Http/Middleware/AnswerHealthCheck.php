<?php

declare(strict_types=1);

namespace Ske\Bridge\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the platform's health route, `GET`/`HEAD /__ske/health`, before the
 * application sees the request.
 *
 * The platform probes it to warm instances, so it has to answer whatever the
 * application does: with maintenance mode on, behind host checks, with
 * authentication on every route, or without Laravel's own `/up`. Running first
 * in the global middleware, and answering a fixed status, is what keeps it
 * independent of all of that.
 */
final class AnswerHealthCheck
{
    public const PATH = '/__ske/health';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getPathInfo() !== self::PATH || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $response = new Response('{"status":"ok"}', 200, ['Content-Type' => 'application/json']);

        if ($request->isMethod('HEAD')) {
            $response->setContent('');
        }

        return $response;
    }
}
