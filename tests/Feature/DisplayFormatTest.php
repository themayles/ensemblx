<?php

use App\Support\Display;
use Illuminate\Support\Carbon;

test('dates read like Sat 19 Dec 2026', function () {
    expect(Display::date(Carbon::parse('2026-12-19')))->toBe('Sat 19 Dec 2026')
        ->and(Display::date(Carbon::parse('2027-01-04')))->toBe('Mon 4 Jan 2027')
        ->and(Display::date(null))->toBeNull();
});

test('times read like 7:30 pm', function () {
    expect(Display::time('19:30'))->toBe('7:30 pm')
        ->and(Display::time('09:05:00'))->toBe('9:05 am')
        ->and(Display::time('00:00'))->toBe('12:00 am')
        ->and(Display::time(Carbon::parse('2026-12-19 12:15')))->toBe('12:15 pm')
        ->and(Display::time(null))->toBeNull()
        ->and(Display::time(''))->toBeNull();
});
