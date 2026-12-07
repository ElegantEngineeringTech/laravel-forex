<?php

declare(strict_types=1);

use Brick\Money\Money;
use Carbon\Carbon;
use Elegantly\Forex\Exceptions\RateLimitExceededException;
use Elegantly\Forex\Forex;
use Elegantly\Forex\Integrations\Frankfurter\FrankfurterClient;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Mimics GET /v2/rates: a list of rows, including the base currency itself,
 * or a 422 error for an unsupported base currency.
 */
function frankfurterResponse(Request $request): PromiseInterface
{
    $query = $request->uri()->query();

    $base = $query->string('base')->value();
    $date = $query->string('date', '2026-12-07')->value();

    $rates = [
        'USD' => ['EUR' => 0.92403, 'GBP' => 0.77053, 'USD' => 1.0],
        'EUR' => ['EUR' => 1.0, 'GBP' => 0.83389, 'USD' => 1.0822],
    ][$base] ?? null;

    if ($rates === null) {
        return Http::response(['status' => 422, 'message' => "invalid currency: {$base}"], 422);
    }

    $rows = collect($rates)
        ->map(fn (float $rate, string $quote) => [
            'date' => $date,
            'base' => $base,
            'quote' => $quote,
            'rate' => $rate,
        ])
        ->values()
        ->all();

    return Http::response(
        json_encode($rows, JSON_PRESERVE_ZERO_FRACTION),
        200,
        ['Content-Type' => 'application/json'],
    );
}

beforeEach(function () {
    config()->set('forex.cache.driver', 'array');
    config()->set('forex.rate_limit.driver', 'array');

    Http::preventStrayRequests();

    Http::fake([
        'api.frankfurter.dev/v2/rates*' => frankfurterResponse(...),
        'forex.example.test/v2/rates*' => frankfurterResponse(...),
    ]);
});

it('fetches the latest rates', function () {
    $rates = new FrankfurterClient(cachingEnabled: false)->latest('USD');

    expect($rates)->toBe([
        'EUR' => 0.92403,
        'GBP' => 0.77053,
        'USD' => 1.0,
    ]);

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://api.frankfurter.dev/v2/rates?base=USD'
        && $request->hasHeader('Accept', 'application/json')
    );
});

it('fetches historical rates for a date', function () {
    $rates = new FrankfurterClient(cachingEnabled: false)->rates(Carbon::create(2024, 1, 14), 'eur');

    expect($rates)->toBe([
        'EUR' => 1.0,
        'GBP' => 0.83389,
        'USD' => 1.0822,
    ]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.frankfurter.dev/v2/rates?base=EUR&date=2024-01-14');
});

it('uses the configured base url', function () {
    config()->set('forex.clients.frankfurter.base_url', 'https://forex.example.test/v2/');

    new FrankfurterClient(cachingEnabled: false)->latest('USD');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://forex.example.test/v2/rates?base=USD');
});

it('falls back to the default base url when the configured value is empty', function () {
    config()->set('forex.clients.frankfurter.base_url', '');

    new FrankfurterClient(cachingEnabled: false)->latest('USD');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.frankfurter.dev/v2/rates?base=USD');
});

it('allows overriding the base url via constructor', function () {
    new FrankfurterClient(baseUrl: 'https://forex.example.test/v2/', cachingEnabled: false)->latest('USD');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://forex.example.test/v2/rates?base=USD');
});

it('ignores malformed response rows', function () {
    Http::fake([
        'malformed.example.test/v2/rates*' => Http::response([
            'invalid-row',
            ['quote' => 'EUR', 'rate' => 0.92],
            ['quote' => 'GBP', 'rate' => 'not-a-number'],
            ['quote' => 123, 'rate' => 1.5],
            ['quote' => 'USD', 'rate' => 1],
        ]),
    ]);

    $rates = new FrankfurterClient(baseUrl: 'https://malformed.example.test/v2', cachingEnabled: false)->latest('USD');

    expect($rates)->toBe([
        'EUR' => 0.92,
        'USD' => 1,
    ]);
});

it('throws when the api rejects the request', function () {
    new FrankfurterClient(cachingEnabled: true)->latest('ABC');
})->throws(RequestException::class, 'invalid currency: ABC');

it('does not cache failed requests', function () {
    $client = new FrankfurterClient(cachingEnabled: true);

    rescue(fn () => $client->latest('ABC'), report: false);
    rescue(fn () => $client->latest('ABC'), report: false);

    Http::assertSentCount(2);
});

it('caches responses when caching is enabled', function () {
    $client = new FrankfurterClient(cachingEnabled: true);

    $client->latest('USD');
    $client->latest('USD');
    $client->rates(Carbon::create(2024, 1, 14), 'USD');
    $client->rates(Carbon::create(2024, 1, 14), 'USD');

    Http::assertSentCount(2);
});

it('does not cache responses when caching is disabled', function () {
    $client = new FrankfurterClient(cachingEnabled: false);

    $client->latest('USD');
    $client->latest('USD');

    Http::assertSentCount(2);
});

it('throttles requests when rate limiting is enabled', function () {
    $client = new FrankfurterClient(cachingEnabled: false, rateLimitingEnabled: true);

    $client->latest('USD');
    $client->latest('USD');
})->throws(RateLimitExceededException::class, 'rate limit reached');

it('can convert money with Frankfurter rates', function () {
    $forex = new Forex(new FrankfurterClient(cachingEnabled: false));

    expect((string) $forex->convert(Money::of(100, 'USD'), 'EUR'))->toBe('EUR 92.40');
    expect((string) $forex->convert(Money::of(100, 'EUR'), 'USD', date: Carbon::create(2024, 1, 14)))->toBe('USD 108.22');
});

it('can be configured as the default client', function () {
    config()->set('forex.client', FrankfurterClient::class);
    app()->forgetScopedInstances();

    expect(app(Forex::class)->getClient())->toBeInstanceOf(FrankfurterClient::class);
    expect(app(Forex::class)->latest('USD'))->toHaveKey('EUR', 0.92403);
});
