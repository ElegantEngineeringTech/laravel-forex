# Laravel Forex

[![Latest Version on Packagist](https://img.shields.io/packagist/v/elegantly/laravel-forex.svg)](https://packagist.org/packages/elegantly/laravel-forex)
[![Total Downloads](https://img.shields.io/packagist/dt/elegantly/laravel-forex.svg)](https://packagist.org/packages/elegantly/laravel-forex)
[![Tests](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/run-tests.yml/badge.svg)](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/run-tests.yml)
[![Laravel Pint](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/pint.yml/badge.svg)](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/pint.yml)
[![PHPStan](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/phpstan.yml/badge.svg)](https://github.com/ElegantEngineeringTech/laravel-forex/actions/workflows/phpstan.yml)

**Laravel Forex** is a simple and flexible package for retrieving the latest and historical foreign exchange rates in your Laravel application.

By default, it uses the free tier from [exchangerate-api.com](https://www.exchangerate-api.com/), but you can easily configure it to use any other Forex provider.

---

## Contents

-   [Features](#features)
-   [Requirements](#requirements)
-   [Installation](#installation)
-   [Configuration](#configuration)
-   [Usage](#usage)
    -   [Latest Rates](#latest-rates)
    -   [Historical Rates](#historical-rates)
    -   [Converting Money](#converting-money)
    -   [Validating Money](#validating-money)
    -   [Refreshing Rates](#refreshing-rates)
-   [Providers](#providers)
    -   [ExchangeRate-Api.com](#exchangerate-apicom)
    -   [Frankfurter](#frankfurter)
    -   [Custom Client](#custom-client)
-   [Caching & Rate Limiting](#caching--rate-limiting)
-   [Testing](#testing)
-   [Changelog](#changelog)
-   [Contributing](#contributing)
-   [Security](#security)
-   [Credits](#credits)
-   [License](#license)

---

## Features

-   Retrieve latest and historical exchange rates for any base currency.
-   Ships with built-in clients for [ExchangeRate-API](https://www.exchangerate-api.com/) and [Frankfurter](https://frankfurter.dev).
-   Convert `Money` instances between currencies with high precision using [`brick/money`](https://github.com/brick/money).
-   Validate money amounts with optional currency-aware minimum and maximum bounds.
-   Built on Laravel's HTTP client, cache, and rate limiter — no extra HTTP dependencies.
-   Build custom providers easily by extending `HttpForexClient` or implementing `ForexClient`.

---

## Requirements

-   PHP `^8.4`
-   Laravel `^13.0`

---

## Installation

Install the package via Composer:

```bash
composer require elegantly/laravel-forex
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag="forex-config"
```

---

## Configuration

The published configuration file lives at `config/forex.php`:

```php
use Brick\Math\RoundingMode;
use Elegantly\Forex\Integrations\ExchangeRateApiFree\ExchangeRateApiFreeConnector;

return [

    /**
     * Rounding mode used when converting money.
     */
    'rounding_mode' => RoundingMode::HalfUp,

    'cache' => [
        'enabled' => true,
        'driver' => env('FOREX_CACHE_DRIVER', env('CACHE_STORE', env('CACHE_DRIVER', 'file'))),
        'expiry_seconds' => 86_400, // 1 day
    ],

    'rate_limit' => [
        'enabled' => false,
        'driver' => env('FOREX_RATE_LIMIT_DRIVER', env('CACHE_STORE', env('CACHE_DRIVER', 'file'))),
        'every_seconds' => 3_600, // 1 hour
    ],

    'client' => ExchangeRateApiFreeConnector::class,

    'clients' => [
        'exchange-rate-api' => [
            'base_url' => env('EXCHANGE_RATE_API_BASE_URL'),
            'token' => env('EXCHANGE_RATE_API_TOKEN'),
        ],
        'exchange-rate-api-free' => [
            'base_url' => env('EXCHANGE_RATE_API_FREE_BASE_URL'),
        ],
        'frankfurter' => [
            'base_url' => env('FRANKFURTER_BASE_URL'),
        ],
    ],

];
```

### Environment Variables

| Variable | Description |
| --- | --- |
| `EXCHANGE_RATE_API_TOKEN` | Your API token when using `ExchangeRateApiConnector`. |
| `EXCHANGE_RATE_API_BASE_URL` | Optional base URL override for `ExchangeRateApiConnector`. |
| `EXCHANGE_RATE_API_FREE_BASE_URL` | Optional base URL override for `ExchangeRateApiFreeConnector`. |
| `FRANKFURTER_BASE_URL` | Optional base URL override for `FrankfurterClient` (useful when self-hosting). |
| `FOREX_CACHE_DRIVER` | The cache store used for Forex responses. |
| `FOREX_RATE_LIMIT_DRIVER` | The cache store used for rate limiting. |

---

## Usage

All public methods are available through the `Forex` facade:

```php
use Elegantly\Forex\Facades\Forex;
```

### Latest Rates

Fetch the latest rates for a given base currency:

```php
$rates = Forex::latest('USD');

$usdToEur = $rates['EUR'];
```

### Historical Rates

Fetch historical rates for a specific date:

```php
use Carbon\Carbon;

$rates = Forex::rates(Carbon::create(2022, 4, 25), 'USD');

$usdToEur = $rates['EUR'];
```

### Converting Money

Convert a `Money` instance from one currency to another:

```php
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Elegantly\Forex\Facades\Forex;

$convertedMoney = Forex::convert(
    money: Money::of(100, 'USD'),
    currency: 'EUR',
);

$convertedMoney->__toString(); // (EUR) 88.84
```

You can also convert against historical rates and override the rounding mode:

```php
use Carbon\Carbon;

$convertedMoney = Forex::convert(
    money: Money::of(100, 'USD'),
    currency: 'EUR',
    roundingMode: RoundingMode::Down,
    date: Carbon::create(2022, 4, 25),
);
```

### Validating Money

Use `ValidMoney` in Laravel validation rules to parse a money value and optionally enforce minimum and maximum amounts:

```php
use Brick\Money\Currency;
use Brick\Money\Money;
use Elegantly\Forex\Rules\ValidMoney;

$validated = $request->validate([
    'amount' => [
        'required',
        new ValidMoney(
            currency: Currency::of('USD'),
            min: Money::of(10, 'EUR'),
            max: Money::of(100, 'EUR'),
        ),
    ],
]);
```

The value is parsed using the selected currency. If `currency` is omitted, the default currency from `elegantly/laravel-money` is used. To read the currency from another field in the validation data, pass its attribute name instead:

```php
$validated = $request->validate([
    'currency' => ['required', 'string'],
    'amount' => ['required', new ValidMoney(currency: 'currency')],
]);
```

When `min` or `max` uses a different currency, the parsed amount is converted using the latest Forex rates before comparison. Bounds are inclusive; validation fails when the amount is below `min` or above `max`.

### Refreshing Rates

By default, rates are cached according to your configuration. To bypass the cache and fetch fresh data:

```php
// Refresh latest rates
Forex::refreshLatest('USD');

// Refresh historical rates
Forex::refreshRates(Carbon::create(2022, 4, 25), 'USD');
```

---

## Providers

All built-in clients extend `HttpForexClient` and use Laravel's HTTP client, cache, and rate limiter.

### ExchangeRate-Api.com

The package ships with two clients for [exchangerate-api.com](https://www.exchangerate-api.com/):

-   `ExchangeRateApiFreeConnector` — uses the free public endpoint. Rates are updated once a day and historical data is not supported.
-   `ExchangeRateApiConnector` — uses the authenticated v6 API. Requires a token and supports historical rates.

To use the paid client, update your config:

```php
use Elegantly\Forex\Integrations\ExchangeRateApi\ExchangeRateApiConnector;

'client' => ExchangeRateApiConnector::class,
```

And add your token to `.env`:

```bash
EXCHANGE_RATE_API_TOKEN=your-api-token
```

### Frankfurter

[Frankfurter](https://frankfurter.dev) is a free, open-source API that publishes reference rates from central banks and other official sources. It needs no API key and supports both latest and historical rates.

-   `FrankfurterClient` — queries the Frankfurter v2 API. A historical date that falls on a weekend or holiday returns the last published rate.

To use it, update your config:

```php
use Elegantly\Forex\Integrations\Frankfurter\FrankfurterClient;

'client' => FrankfurterClient::class,
```

Frankfurter can be self-hosted. To point the client at your own instance, set its base URL in `.env`:

```bash
FRANKFURTER_BASE_URL=https://frankfurter.example.com/v2
```

### Custom Client

Want to use a different provider? Extend `HttpForexClient` to get Laravel's HTTP client, caching, and rate limiting out of the box:

```php
use Carbon\CarbonInterface;
use Elegantly\Forex\Integrations\HttpForexClient;

class MyCustomForexClient extends HttpForexClient
{
    public function __construct()
    {
        parent::__construct('https://api.example.com/v1');
    }

    protected function fetchLatest(string $currency): array
    {
        return $this->request()->get("latest/{$currency}")->json('rates', []);
    }

    protected function fetchRates(CarbonInterface $date, string $currency): array
    {
        return $this->request()->get("rates/{$date->format('Y-m-d')}/{$currency}")->json('rates', []);
    }
}
```

Override `request()` if you need to add authentication headers, timeouts, or retries. You can also implement the `ForexClient` interface directly if you don't need the built-in HTTP client.

Then set it as the active client:

```php
'client' => \App\Services\MyCustomForexClient::class,
```

---

## Caching & Rate Limiting

`HttpForexClient` uses Laravel's cache and rate limiter to reduce API calls and avoid hitting provider limits:

-   **Caching** is enabled by default and stores responses for the configured `expiry_seconds`. Failed requests are never cached.
-   **Rate limiting** is disabled by default. When enabled, outgoing requests are throttled to one per `every_seconds` interval (cached responses do not count against the limit). Exceeding the limit throws `Elegantly\Forex\Exceptions\RateLimitExceededException` with `$client` and `$retryAfter` properties.

Both features use the cache stores configured in `config/forex.php`.

---

## Testing

Run the test suite with:

```bash
composer test
```

Run the static analysis suite with:

```bash
composer analyse
```

Format the code with:

```bash
composer format
```

---

## Changelog

See the [CHANGELOG](CHANGELOG.md) for details on recent updates.

---

## Contributing

Contributions are welcome! Please read the [CONTRIBUTING](CONTRIBUTING.md) guide for details.

---

## Security

If you discover any security-related issues, please refer to our [security policy](../../security/policy).

---

## Credits

-   [Quentin Gabriele](https://github.com/QuentinGab)
-   [All Contributors](../../contributors)

---

## License

This package is open-source software licensed under the [MIT license](LICENSE.md).
