<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Elegantly\Forex\Exceptions\RateLimitExceededException;
use Elegantly\Forex\Integrations\HttpForexClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

function makeHttpForexClient(
    string $baseUrl = 'https://rates.example.test/v1/',
    ?bool $cachingEnabled = null,
    ?bool $rateLimitingEnabled = null,
    int $maxAttempts = 1,
): HttpForexClient {
    return new class($baseUrl, $cachingEnabled, $rateLimitingEnabled, $maxAttempts) extends HttpForexClient
    {
        public function __construct(
            string $baseUrl,
            ?bool $cachingEnabled,
            ?bool $rateLimitingEnabled,
            private readonly int $maxAttempts,
        ) {
            parent::__construct($baseUrl, $cachingEnabled, $rateLimitingEnabled);
        }

        protected function fetchLatest(string $currency): array
        {
            /** @var array<string, int|float> */
            return $this->request()->get("latest/{$currency}")->json('rates', []);
        }

        protected function fetchRates(CarbonInterface $date, string $currency): array
        {
            /** @var array<string, int|float> */
            return $this->request()->get("rates/{$date->format('Y-m-d')}/{$currency}")->json('rates', []);
        }

        protected function rateLimitMaxAttempts(): int
        {
            return $this->maxAttempts;
        }
    };
}

beforeEach(function () {
    config()->set('forex.cache.driver', 'array');
    config()->set('forex.rate_limit.driver', 'array');

    Http::preventStrayRequests();

    Http::fake([
        'rates.example.test/v1/latest/USD' => Http::response(['rates' => ['EUR' => 0.92, 'USD' => 1]]),
        'rates.example.test/v1/latest/EUR' => Http::response(['rates' => ['USD' => 1.08, 'EUR' => 1]]),
        'rates.example.test/v1/latest/BAD' => Http::response(['error' => 'invalid currency'], 422),
        'rates.example.test/v1/rates/2024-01-14/USD' => Http::response(['rates' => ['EUR' => 0.91, 'USD' => 1]]),
        'other.example.test/v1/latest/USD' => Http::response(['rates' => ['EUR' => 0.95, 'USD' => 1]]),
    ]);
});

it('normalizes currency codes and strips trailing slashes from the base url', function () {
    $client = makeHttpForexClient(cachingEnabled: false);

    expect($client->latest('usd'))->toBe(['EUR' => 0.92, 'USD' => 1]);
    expect($client->rates(Carbon::create(2024, 1, 14), 'usd'))->toBe(['EUR' => 0.91, 'USD' => 1]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://rates.example.test/v1/latest/USD'
        && $request->hasHeader('Accept', 'application/json')
    );
    Http::assertSent(fn (Request $request) => $request->url() === 'https://rates.example.test/v1/rates/2024-01-14/USD');
});

it('shares cache entries across currency casing and separates latest from historical rates', function () {
    $client = makeHttpForexClient(cachingEnabled: true);

    $client->latest('usd');
    $client->latest('USD');
    $client->rates(Carbon::create(2024, 1, 14), 'usd');
    $client->rates(Carbon::create(2024, 1, 14), 'USD');

    Http::assertSentCount(2);
});

it('isolates cache entries by base url', function () {
    $first = makeHttpForexClient(baseUrl: 'https://rates.example.test/v1', cachingEnabled: true);
    $second = makeHttpForexClient(baseUrl: 'https://other.example.test/v1', cachingEnabled: true);

    expect($first->latest('USD'))->toBe(['EUR' => 0.92, 'USD' => 1]);
    expect($second->latest('USD'))->toBe(['EUR' => 0.95, 'USD' => 1]);

    Http::assertSentCount(2);
});

it('does not cache failed requests', function () {
    $client = makeHttpForexClient(cachingEnabled: true);

    expect(fn () => $client->latest('BAD'))->toThrow(RequestException::class);
    expect(fn () => $client->latest('BAD'))->toThrow(RequestException::class);

    Http::assertSentCount(2);
});

it('throttles outgoing requests without sending blocked calls', function () {
    $client = makeHttpForexClient(cachingEnabled: false, rateLimitingEnabled: true);

    $client->latest('USD');

    try {
        $client->latest('USD');
        $this->fail('Expected RateLimitExceededException to be thrown.');
    } catch (RateLimitExceededException $exception) {
        expect($exception->client)->toBe($client::class);
        expect($exception->retryAfter)->toBeGreaterThan(0);
        expect($exception->getMessage())->toContain('rate limit reached');
    }

    Http::assertSentCount(1);
});

it('does not count cached hits against the rate limit', function () {
    $client = makeHttpForexClient(cachingEnabled: true, rateLimitingEnabled: true);

    expect($client->latest('USD'))->toBe(['EUR' => 0.92, 'USD' => 1]);
    expect($client->latest('USD'))->toBe(['EUR' => 0.92, 'USD' => 1]);

    expect(fn () => $client->latest('EUR'))->toThrow(RateLimitExceededException::class, 'rate limit reached');

    Http::assertSentCount(1);
});

it('respects custom max attempts on the rate limiter', function () {
    $client = makeHttpForexClient(cachingEnabled: false, rateLimitingEnabled: true, maxAttempts: 2);

    $client->latest('USD');
    $client->latest('EUR');

    expect(fn () => $client->latest('USD'))->toThrow(RateLimitExceededException::class, 'rate limit reached');

    Http::assertSentCount(2);
});

it('falls back to the default cache store when the configured driver is null or empty', function () {
    config()->set('cache.default', 'array');
    config()->set('forex.cache.driver', null);
    config()->set('forex.rate_limit.driver', '');

    $client = makeHttpForexClient(cachingEnabled: true, rateLimitingEnabled: true);

    $client->latest('USD');
    $client->latest('USD');

    Http::assertSentCount(1);
});
