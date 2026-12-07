<?php

declare(strict_types=1);

use Carbon\Carbon;
use Elegantly\Forex\Integrations\ExchangeRateApi\ExchangeRateApiConnector;
use Elegantly\Forex\Integrations\ExchangeRateApiFree\ExchangeRateApiFreeConnector;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('fetches latest rates from the free ExchangeRate-API endpoint', function () {
    Http::fake([
        'open.er-api.com/v6/latest/USD' => Http::response([
            'result' => 'success',
            'rates' => ['USD' => 1, 'EUR' => 0.87807, 'GBP' => 0.746061],
        ]),
    ]);

    $rates = new ExchangeRateApiFreeConnector(cachingEnabled: false)->latest('usd');

    expect($rates)->toBe([
        'USD' => 1,
        'EUR' => 0.87807,
        'GBP' => 0.746061,
    ]);

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://open.er-api.com/v6/latest/USD'
        && $request->hasHeader('Accept', 'application/json')
    );
});

it('rejects historical rate requests on the free ExchangeRate-API endpoint', function () {
    new ExchangeRateApiFreeConnector(cachingEnabled: false)->rates(Carbon::create(2024, 1, 14), 'USD');
})->throws(BadMethodCallException::class, 'does not support historical data');

it('fetches latest and historical rates from the paid ExchangeRate-API endpoint', function () {
    config()->set('forex.clients.exchange-rate-api.token', 'secret-token');

    Http::fake([
        'v6.exchangerate-api.com/v6/latest/USD' => Http::response([
            'result' => 'success',
            'conversion_rates' => ['USD' => 1, 'EUR' => 0.92],
        ]),
        'v6.exchangerate-api.com/v6/history/USD/2024/1/14' => Http::response([
            'result' => 'success',
            'conversion_rates' => ['USD' => 1, 'EUR' => 0.91],
        ]),
    ]);

    $client = new ExchangeRateApiConnector(cachingEnabled: false);

    expect($client->latest('usd'))->toBe(['USD' => 1, 'EUR' => 0.92]);
    expect($client->rates(Carbon::create(2024, 1, 14), 'usd'))->toBe(['USD' => 1, 'EUR' => 0.91]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://v6.exchangerate-api.com/v6/latest/USD'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && $request->hasHeader('Accept', 'application/json')
    );
    Http::assertSent(fn (Request $request) => $request->url() === 'https://v6.exchangerate-api.com/v6/history/USD/2024/1/14'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
    );
});

it('allows passing the ExchangeRate-API token to the constructor', function () {
    Http::fake([
        'v6.exchangerate-api.com/v6/latest/EUR' => Http::response([
            'conversion_rates' => ['EUR' => 1, 'USD' => 1.08],
        ]),
    ]);

    $rates = new ExchangeRateApiConnector(token: 'custom-token', cachingEnabled: false)->latest('EUR');

    expect($rates)->toBe(['EUR' => 1, 'USD' => 1.08]);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer custom-token'));
});

it('allows overriding base urls via config or constructor for ExchangeRate-API clients', function () {
    config()->set('forex.clients.exchange-rate-api-free.base_url', 'https://free.example.test/v6/');
    config()->set('forex.clients.exchange-rate-api.base_url', 'https://paid.example.test/v6/');
    config()->set('forex.clients.exchange-rate-api.token', 'secret-token');

    Http::fake([
        'free.example.test/v6/latest/USD' => Http::response(['rates' => ['USD' => 1, 'EUR' => 0.9]]),
        'paid.example.test/v6/latest/USD' => Http::response(['conversion_rates' => ['USD' => 1, 'EUR' => 0.91]]),
        'custom.example.test/v6/latest/USD' => Http::response(['rates' => ['USD' => 1, 'EUR' => 0.92]]),
    ]);

    expect(new ExchangeRateApiFreeConnector(cachingEnabled: false)->latest('USD'))->toBe(['USD' => 1, 'EUR' => 0.9]);
    expect(new ExchangeRateApiConnector(cachingEnabled: false)->latest('USD'))->toBe(['USD' => 1, 'EUR' => 0.91]);
    expect(new ExchangeRateApiFreeConnector(baseUrl: 'https://custom.example.test/v6/', cachingEnabled: false)->latest('USD'))->toBe(['USD' => 1, 'EUR' => 0.92]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://free.example.test/v6/latest/USD');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://paid.example.test/v6/latest/USD');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://custom.example.test/v6/latest/USD');
});
