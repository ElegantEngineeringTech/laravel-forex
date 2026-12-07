<?php

declare(strict_types=1);

namespace Elegantly\Forex\Integrations\ExchangeRateApi;

use Carbon\CarbonInterface;
use Elegantly\Forex\Integrations\HttpForexClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Config;
use Override;

/**
 * Authenticated exchange rate API supporting latest and historical rates.
 *
 * @see https://www.exchangerate-api.com/docs/overview
 */
class ExchangeRateApiConnector extends HttpForexClient
{
    public const string DEFAULT_BASE_URL = 'https://v6.exchangerate-api.com/v6';

    public readonly string $token;

    public function __construct(
        ?string $token = null,
        ?string $baseUrl = null,
        ?bool $cachingEnabled = null,
        ?bool $rateLimitingEnabled = null,
    ) {
        /** @var ?string */
        $configuredBaseUrl = Config::get('forex.clients.exchange-rate-api.base_url');

        parent::__construct(
            baseUrl: $baseUrl ?: $configuredBaseUrl ?: static::DEFAULT_BASE_URL,
            cachingEnabled: $cachingEnabled,
            rateLimitingEnabled: $rateLimitingEnabled,
        );

        $this->token = $token ?? Config::string('forex.clients.exchange-rate-api.token');
    }

    #[Override]
    protected function request(): PendingRequest
    {
        return parent::request()->withToken($this->token);
    }

    #[Override]
    protected function fetchLatest(string $currency): array
    {
        return $this->parseRates(
            $this->request()->get("latest/{$currency}")->json('conversion_rates')
        );
    }

    #[Override]
    protected function fetchRates(CarbonInterface $date, string $currency): array
    {
        return $this->parseRates(
            $this->request()->get("history/{$currency}/{$date->year}/{$date->month}/{$date->day}")->json('conversion_rates')
        );
    }

    /**
     * @return array<string, int|float>
     */
    protected function parseRates(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $rates = [];

        foreach ($data as $quote => $rate) {
            if (is_string($quote) && (is_int($rate) || is_float($rate))) {
                $rates[$quote] = $rate;
            }
        }

        return $rates;
    }
}
