<?php

declare(strict_types=1);

namespace Elegantly\Forex\Integrations\Frankfurter;

use Carbon\CarbonInterface;
use Elegantly\Forex\Integrations\HttpForexClient;
use Illuminate\Support\Facades\Config;
use Override;

/**
 * Free and open-source exchange rates published by central banks and official sources.
 * No API key required, supports latest and historical rates.
 *
 * Historical rates requested for a non-business day carry the last published rate forward.
 *
 * @see https://frankfurter.dev
 */
class FrankfurterClient extends HttpForexClient
{
    public const string DEFAULT_BASE_URL = 'https://api.frankfurter.dev/v2';

    public function __construct(
        ?string $baseUrl = null,
        ?bool $cachingEnabled = null,
        ?bool $rateLimitingEnabled = null,
    ) {
        /** @var ?string */
        $configuredBaseUrl = Config::get('forex.clients.frankfurter.base_url');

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
            $this->request()->get('rates', [
                'base' => $currency,
            ])->json()
        );
    }

    #[Override]
    protected function fetchRates(CarbonInterface $date, string $currency): array
    {
        return $this->parseRates(
            $this->request()->get('rates', [
                'base' => $currency,
                'date' => $date->format('Y-m-d'),
            ])->json()
        );
    }

    /**
     * Map the API rows to a `quote => rate` array.
     *
     * The API responds with a list of rows such as:
     * [{"date": "2024-01-15", "base": "USD", "quote": "EUR", "rate": 0.9123}, ...]
     *
     * @return array<string, int|float>
     */
    protected function parseRates(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $rates = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $quote = $row['quote'] ?? null;
            $rate = $row['rate'] ?? null;

            if (is_string($quote) && (is_int($rate) || is_float($rate))) {
                $rates[$quote] = $rate;
            }
        }

        return $rates;
    }
}
