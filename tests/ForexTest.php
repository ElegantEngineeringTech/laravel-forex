<?php

declare(strict_types=1);

use Brick\Money\Money;
use Elegantly\Forex\Facades\Forex;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'open.er-api.com/v6/latest/USD' => Http::response([
            'result' => 'success',
            'base_code' => 'USD',
            'rates' => [
                'USD' => 1,
                'EUR' => 0.87807,
                'GBP' => 0.746061,
            ],
        ]),
    ]);
});

it('can query forex latest rates', function () {
    $rates = Forex::latest('USD');

    expect($rates)
        ->toBeArray()
        ->toHaveKey('EUR');

    expect((float) $rates['USD'])->toBe(1.0);
});

it('can convert money to another currency', function ($money, $expected) {
    $converted = Forex::convert(
        $money,
        $expected->getCurrency(),
    );

    expect((string) $converted)->toBe((string) $expected);
})->with([
    [Money::of(100, 'USD'), Money::of('100', 'USD')],
    [Money::of(100, 'USD'), Money::of('87.81', 'EUR')],
    [Money::of(100, 'USD'), Money::of('74.61', 'GBP')],
]);
