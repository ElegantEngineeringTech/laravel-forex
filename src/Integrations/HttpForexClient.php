<?php

declare(strict_types=1);

namespace Elegantly\Forex\Integrations;

use Carbon\CarbonInterface;
use Closure;
use Elegantly\Forex\Exceptions\RateLimitExceededException;
use Elegantly\Forex\ForexClient;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Override;

abstract class HttpForexClient implements ForexClient
{
    public readonly string $baseUrl;

    public readonly bool $cachingEnabled;

    public readonly bool $rateLimitingEnabled;

    public function __construct(
        string $baseUrl,
        ?bool $cachingEnabled = null,
        ?bool $rateLimitingEnabled = null,
    ) {
        $this->baseUrl = mb_rtrim($baseUrl, '/');
        $this->cachingEnabled = $cachingEnabled ?? Config::boolean('forex.cache.enabled', true);
        $this->rateLimitingEnabled = $rateLimitingEnabled ?? Config::boolean('forex.rate_limit.enabled', false);
    }

    #[Override]
    public function latest(string $currency): array
    {
        $currency = mb_strtoupper($currency);

        return $this->remember(
            key: $this->cacheKey('latest', $currency),
            callback: fn (): array => $this->fetchLatest($currency),
        );
    }

    #[Override]
    public function rates(CarbonInterface $date, string $currency): array
    {
        $currency = mb_strtoupper($currency);

        return $this->remember(
            key: $this->cacheKey('rates', $currency, $date->format('Y-m-d')),
            callback: fn (): array => $this->fetchRates($date, $currency),
        );
    }

    /**
     * @return array<string, int|float>
     */
    abstract protected function fetchLatest(string $currency): array;

    /**
     * @return array<string, int|float>
     */
    abstract protected function fetchRates(CarbonInterface $date, string $currency): array;

    protected function request(): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->throw();

        if ($this->rateLimitingEnabled) {
            $request->beforeSending(fn () => $this->throttle());
        }

        return $request;
    }

    /**
     * @param  Closure(): array<string, int|float>  $callback
     * @return array<string, int|float>
     */
    protected function remember(string $key, Closure $callback): array
    {
        if (! $this->cachingEnabled) {
            return $callback();
        }

        /** @var array<string, int|float> */
        return $this->cacheStore(Config::get('forex.cache.driver'))->remember(
            key: $key,
            ttl: $this->cacheExpiryInSeconds(),
            callback: $callback,
        );
    }

    protected function cacheKey(string ...$segments): string
    {
        return 'forex:rates:'.sha1(implode(':', [
            static::class,
            $this->baseUrl,
            ...$segments,
        ]));
    }

    protected function cacheExpiryInSeconds(): int
    {
        return Config::integer('forex.cache.expiry_seconds', 86_400);
    }

    protected function cacheStore(mixed $driver = null): Repository
    {
        return Cache::store(is_string($driver) && $driver !== '' ? $driver : null);
    }

    protected function throttle(): void
    {
        $limiter = new RateLimiter($this->cacheStore(Config::get('forex.rate_limit.driver')));
        $key = $this->rateLimitKey();

        if ($limiter->tooManyAttempts($key, $this->rateLimitMaxAttempts())) {
            throw new RateLimitExceededException(
                client: static::class,
                retryAfter: $limiter->availableIn($key),
            );
        }

        $limiter->hit($key, $this->rateLimitDecaySeconds());
    }

    protected function rateLimitKey(): string
    {
        return 'forex:rate-limit:'.sha1(static::class.':'.$this->baseUrl);
    }

    protected function rateLimitMaxAttempts(): int
    {
        return 1;
    }

    protected function rateLimitDecaySeconds(): int
    {
        return Config::integer('forex.rate_limit.every_seconds', 3_600);
    }
}
