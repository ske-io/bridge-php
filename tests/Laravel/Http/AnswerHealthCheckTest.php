<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Ske\Bridge\Laravel\Http\Middleware\AnswerHealthCheck;
use Symfony\Component\HttpFoundation\Response;

function healthResponse(string $method, string $path): Response
{
    return (new AnswerHealthCheck)->handle(
        Request::create($path, $method),
        fn (): Response => new Response('reached the application', 418),
    );
}

it('answers the health route itself, with the status the platform expects', function () {
    $response = healthResponse('GET', '/__ske/health');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('application/json')
        ->and(json_decode((string) $response->getContent(), true))->toBe(['status' => 'ok']);
});

it('answers HEAD without a body', function () {
    $response = healthResponse('HEAD', '/__ske/health');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('');
});

it('passes every other request to the application', function (string $method, string $path) {
    expect(healthResponse($method, $path)->getStatusCode())->toBe(418);
})->with([
    'another path' => ['GET', '/up'],
    'a path below it' => ['GET', '/__ske/health/more'],
    'the queue route' => ['POST', '/__ske/queue'],
    'another method' => ['POST', '/__ske/health'],
]);
