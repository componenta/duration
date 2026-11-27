<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Duration;

it('parses and normalizes fixed ISO 8601 durations', function (): void {
    $duration = Duration::fromISO8601('PT90S');

    expect($duration->toISO8601())->toBe('PT1M30S')
        ->and($duration->toSeconds())->toBe(90)
        ->and($duration->toArray())->toBe([
            'years' => 0,
            'months' => 0,
            'days' => 0,
            'hours' => 0,
            'minutes' => 0,
            'seconds' => 90,
        ]);
});

it('keeps calendar components separate from fixed seconds', function (): void {
    $duration = Duration::ofMonths(1);

    expect($duration->hasCalendarComponents())->toBeTrue()
        ->and(fn () => $duration->toSeconds())->toThrow(\RuntimeException::class);
});

it('calculates elapsed duration between timestamps', function (): void {
    $start = new \DateTimeImmutable('2026-01-01 00:00:00 UTC');
    $end = new \DateTimeImmutable('2026-01-01 01:01:10 UTC');

    expect(Duration::betweenElapsed($start, $end)->toISO8601())->toBe('PT1H1M10S');
});


it('preserves the difference between elapsed hours and calendar days across DST', function (): void {
    $base = new \DateTimeImmutable('2026-03-29 00:00:00', new \DateTimeZone('Europe/Stockholm'));
    $day = Duration::fromISO8601('P1D');
    $hours = Duration::fromISO8601('PT24H');
    expect($day->isFixed())->toBeFalse()
        ->and($hours->isFixed())->toBeTrue()
        ->and($hours->normalized()->toISO8601())->toBe('PT24H')
        ->and($hours->toSeconds())->toBe(86400)
        ->and($day->toSecondsFrom($base))->toBe(82800)
        ->and($hours->toSecondsFrom($base))->toBe(86400)
        ->and(Duration::fromSeconds(86400)->toISO8601())->toBe('PT24H');
});

it('rejects calendar duration in fixed range comparisons', function (): void {
    expect(fn () => Duration::ofMonths(1)->isBetween(Duration::zero(), Duration::ofSeconds(100)))
        ->toThrow(\RuntimeException::class);
});

it('rejects invalid ISO strings and overflowing components consistently', function (string $value): void {
    expect(Duration::validate($value))->toBeFalse()
        ->and(fn () => Duration::fromISO8601($value))->toThrow(\Throwable::class);
})->with(['P', 'PT', 'P1WT1S', 'P1W1D', "PT1S\n", 'PT999999999999999999999999S', 'PT' . PHP_INT_MAX . 'H']);

it('parses integer boundaries without silent saturation', function (): void {
    expect(Duration::fromISO8601('PT' . PHP_INT_MAX . 'S')->toSeconds())->toBe(PHP_INT_MAX)
        ->and(Duration::validate('PT' . PHP_INT_MAX . 'S'))->toBeTrue();
});

it('does not silently discard fractional date intervals', function (): void {
    $interval = new \DateInterval('PT1S');
    $interval->f = 0.5;
    expect(fn () => Duration::fromDateInterval($interval))->toThrow(\InvalidArgumentException::class);
    $start = new \DateTimeImmutable('2026-01-01 00:00:00.500000 UTC');
    $end = new \DateTimeImmutable('2026-01-01 00:00:01.000000 UTC');
    expect(fn () => Duration::betweenElapsed($start, $end))->toThrow(\InvalidArgumentException::class);
});

it('rejects relative date expressions that cannot be represented by components', function (): void {
    $interval = \DateInterval::createFromDateString('next monday');
    expect(fn () => Duration::fromDateInterval($interval))->toThrow(\InvalidArgumentException::class);
});

it('preserves fractional reference time when adding whole elapsed seconds', function (): void {
    $base = new \DateTimeImmutable('2026-03-29 00:00:00.123456', new \DateTimeZone('Europe/Stockholm'));
    $end = Duration::ofHours(24)->applyTo($base);
    expect($end->format('Y-m-d H:i:s.u P'))->toBe('2026-03-30 01:00:00.123456 +02:00');
});

it('roundtrips large fixed durations through DateInterval without parser limits', function (): void {
    $duration = Duration::ofSeconds(PHP_INT_MAX);
    expect(Duration::fromDateInterval($duration->toDateInterval())->toSeconds())->toBe(PHP_INT_MAX);
});

it('escapes percent and preserves literal NUL in custom formatting', function (): void {
    expect(Duration::ofDays(1)->format("%%T\0%D"))->toBe("%T\0" . '01');
});

it('rejects huge calendar components before native date arithmetic can wrap', function (): void {
    $base = new \DateTimeImmutable('2026-01-01T00:00:00Z');
    expect(fn () => Duration::ofDays(PHP_INT_MAX)->applyTo($base))->toThrow(\OverflowException::class)
        ->and(fn () => Duration::ofYears(PHP_INT_MAX)->applyTo($base))->toThrow(\OverflowException::class)
        ->and(fn () => Duration::ofMonths(PHP_INT_MAX)->applyTo($base))->toThrow(\OverflowException::class);
    if (PHP_INT_SIZE >= 8) {
        expect(fn () => Duration::ofDays(1 << 60)->applyTo($base))->toThrow(\OverflowException::class);
    }
});

it('computes an absolute calendar difference from the earlier endpoint', function (string $first, string $last): void {
    $start = new \DateTimeImmutable($first, new \DateTimeZone('UTC'));
    $end = new \DateTimeImmutable($last, new \DateTimeZone('UTC'));
    $forward = Duration::between($start, $end);
    $reverse = Duration::between($end, $start);

    expect($forward->equals($reverse))->toBeTrue()
        ->and($forward->applyTo($start)->getTimestamp())->toBe($end->getTimestamp());
})->with([
    ['2025-01-31', '2025-03-01'],
    ['2024-02-29', '2025-02-28'],
]);

it('reconstructs the later instant across time zone transitions', function (string $zone, string $first, string $last): void {
    $tz = new \DateTimeZone($zone);
    $start = (new \DateTimeImmutable($first))->setTimezone($tz);
    $end = (new \DateTimeImmutable($last))->setTimezone($tz);

    $duration = Duration::between($start, $end);
    expect($duration->equals(Duration::between($end, $start)))->toBeTrue()
        ->and($duration->applyTo($start)->format('U.u'))->toBe($end->format('U.u'))
        ->and($duration->toSecondsFrom($start))->toBe($end->getTimestamp() - $start->getTimestamp());
})->with([
    ['Europe/Stockholm', '2026-03-28T02:43:20+01:00', '2026-03-29T03:00:00+02:00'],
    ['Europe/Stockholm', '2026-10-24T02:30:00+02:00', '2026-10-25T02:15:00+01:00'],
    ['Australia/Lord_Howe', '2010-04-02T22:13:20+11:00', '2010-04-04T01:30:00+10:30'],
    ['Pacific/Apia', '2011-12-29T14:00:00-10:00', '2011-12-31T12:00:00+14:00'],
    ['Europe/Stockholm', '2026-03-28T02:43:20.123456+01:00', '2026-03-29T04:00:00.123456+02:00'],
]);

it('uses the earlier endpoint time zone and treats equal instants as zero', function (): void {
    $start = new \DateTimeImmutable('2026-03-28 02:30:00', new \DateTimeZone('Europe/Stockholm'));
    $end = new \DateTimeImmutable('2026-03-29T01:00:00Z');
    $duration = Duration::between($start, $end);

    expect($duration->applyTo($start)->getTimestamp())->toBe($end->getTimestamp())
        ->and($duration->equals(Duration::between($end, $start)))->toBeTrue()
        ->and(Duration::between($start, $start->setTimezone(new \DateTimeZone('UTC')))->isZero())->toBeTrue();
});

it('rejects all inverted native intervals, not only invert equal to one', function (int $invert): void {
    $interval = new \DateInterval('PT1S');
    $interval->invert = $invert;

    expect(fn () => Duration::fromDateInterval($interval))
        ->toThrow(\InvalidArgumentException::class);
})->with([1, 2, -1]);

it('accepts a native interval whose invert flag is zero', function (): void {
    $interval = new \DateInterval('PT1S');
    $interval->invert = 0;

    expect(Duration::fromDateInterval($interval)->toSeconds())->toBe(1);
});

it('applies fixed durations exactly at platform timestamp boundaries or rejects overflow', function (): void {
    foreach ([PHP_INT_MIN, PHP_INT_MIN + 1, -1, 0, 1, PHP_INT_MAX - 1, PHP_INT_MAX] as $timestamp) {
        $date = new \DateTimeImmutable('@' . $timestamp);

        foreach ([0, 1, 86400, PHP_INT_MAX] as $seconds) {
            $expected = $timestamp + $seconds;
            $duration = Duration::ofSeconds($seconds);

            if (is_int($expected)) {
                expect($duration->applyTo($date)->getTimestamp())->toBe($expected);
            } else {
                expect(fn () => $duration->applyTo($date))->toThrow(\OverflowException::class);
            }
        }
    }
});
