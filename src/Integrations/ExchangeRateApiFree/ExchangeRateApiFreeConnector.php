<?php

declare(strict_types=1);

namespace Elegantly\Forex\Integrations\ExchangeRateApiFree;

use BadMethodCallException;
use Carbon\CarbonInterface;
use Elegantly\Forex\Integrations\HttpForexClient;
use Illuminate\Support\Facades\Config;
use Override;

/**
 * Free exchange rate values updated once a day.
 *
 * @see https://www.exchangerate-api.com/docs/free
 */
class ExchangeRateApiFreeConnector extends HttpForexClient
{
    public const string DEFAULT_BASE_URL = 'https://open.er-api.com/v6';

    public function __construct(
        ?string $baseUrl = null,
        ?bool $cachingEnabled = null,
        ?bool $rateLimitingEnabled = null,
    ) {
        /** @var ?string */
        $configuredBaseUrl = Config::get('forex.clients.exchange-rate-api-free.base_url');

        parent::__construct(
            baseUrl: $baseUrl ?: $configuredBaseUrl ?: static::DEFAULT_BASE_URL,
            cachingEnabled: $cachingEnabled,
            rateLimitingEnabled: $rateLimitingEnabled,
        );
    }

    #[Override]
    protected function fetchLatest(string $currency): array
    {
        return $this->parseRates(
            $this->request()->get("latest/{$currency}")->json('rates')
        );
    }

    #[Override]
    protected function fetchRates(CarbonInterface $date, string $currency): array
    {
        throw new BadMethodCallException(static::class.' does not support historical data.');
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
