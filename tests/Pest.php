<?php

declare(strict_types=1);

use Elegantly\Forex\Tests\TestCase;
use Illuminate\Support\Facades\Http;

uses(TestCase::class)->in(__DIR__);

uses()
    ->beforeEach(function () {
        config()->set('forex.cache.driver', 'array');
        config()->set('forex.rate_limit.driver', 'array');

        Http::preventStrayRequests();
    })
    ->in(__DIR__);
