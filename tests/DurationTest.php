<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Duration;

it('expands whole weeks into calendar days and checks their range before multiplication', function (): void {
    $weeks = Duration::fromISO8601('P002W');
    $limit = intdiv(PHP_INT_MAX, 7);

    expect($weeks->equals(Duration::ofWeeks(2)))->toBeTrue()
        ->and((string) $weeks)->toBe('P14D')
        ->and($weeks->isFixed())->toBeFalse()
        ->and(Duration::fromISO8601("P{$limit}W")->days)->toBe($limit * 7)
        ->and(Duration::validate('P' . ($limit + 1) . 'W'))->toBeFalse()
        ->and(fn () => Duration::ofWeeks($limit + 1))->toThrow(\OverflowException::class)
        ->and(fn () => Duration::ofWeeks(-1))->toThrow(\InvalidArgumentException::class);
});

it('converts elapsed seconds to complete units without rounding up', function (): void {
    $elapsed = Duration::fromSeconds(2 * 604800 - 1);
    $calendar = Duration::ofWeeks(2);

    expect($elapsed->toWeeks())->toBe(1)
        ->and($elapsed->toDays())->toBe(13)
        ->and($elapsed->toHours())->toBe(335)
        ->and($elapsed->toMinutes())->toBe(20159)
        ->and($elapsed->format('%T %%T'))->toBe('1209599 %T')
        ->and($elapsed->isShorterThan(Duration::ofHours(336)))->toBeTrue()
        ->and($elapsed->isLongerThan(Duration::ofHours(335)))->toBeTrue();
    foreach (['toWeeks', 'toDays', 'toHours', 'toMinutes'] as $conversion) {
        expect(fn () => $calendar->$conversion())->toThrow(\RuntimeException::class);
    }
});

it('preserves calendar units when normalizing clock overflow for JSON and ISO', function (): void {
    $duration = Duration::fromISO8601('P1Y13M32DT23H60M61S');
    $json = json_decode(json_encode($duration, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

    expect($json['iso8601'])->toBe('P1Y13M32DT24H1M1S')
        ->and($json['components'])->toBe(Duration::fromISO8601($json['iso8601'])->toArray())
        ->and($duration->subtractComponents(Duration::ofYears(1))->toISO8601())->toBe('P13M32DT24H1M1S')
        ->and($duration->minutes)->toBe(60);
});

it('rejects negative values and overflow in the combined clock components', function (): void {
    $hours = intdiv(PHP_INT_MAX, 3600);
    $seconds = PHP_INT_MAX % 3600 + 1;

    expect(fn () => Duration::fromSeconds(-1))->toThrow(\InvalidArgumentException::class)
        ->and(fn () => Duration::ofMonths(-1))->toThrow(\InvalidArgumentException::class)
        ->and(fn () => Duration::of(hours: $hours, seconds: $seconds))->toThrow(\OverflowException::class)
        ->and(Duration::validate("PT{$hours}H{$seconds}S"))->toBeFalse();
});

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

it('rejects invalid ISO strings and overflowing components consistently', function (string $value, string $exception): void {
    expect(Duration::validate($value))->toBeFalse()
        ->and(fn () => Duration::fromISO8601($value))->toThrow($exception);
})->with([
    ['P', \InvalidArgumentException::class],
    ['PT', \InvalidArgumentException::class],
    ['P1WT1S', \InvalidArgumentException::class],
    ['P1W1D', \InvalidArgumentException::class],
    ["PT1S\n", \InvalidArgumentException::class],
    ['PT999999999999999999999999S', \OverflowException::class],
    ['PT' . PHP_INT_MAX . 'H', \OverflowException::class],
]);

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

it('reports calendar applications beyond the native timestamp limit as overflow', function (): void {
    $base = new \DateTimeImmutable('@' . PHP_INT_MAX);
    $day = Duration::ofDays(1);

    expect(fn () => $day->applyTo($base))->toThrow(\OverflowException::class)
        ->and(fn () => $day->toSecondsFrom($base))->toThrow(\OverflowException::class);
});

it('uses the platform timestamp range for elapsed conversions and differences', function (): void {
    $start = new \DateTimeImmutable('2040-01-02T00:00:00Z');
    $end = new \DateTimeImmutable('2040-01-03T00:00:00Z');
    $second = Duration::ofSeconds(1);

    if (PHP_INT_SIZE === 4) {
        expect(fn () => $second->applyTo($start))->toThrow(\OverflowException::class)
            ->and(fn () => Duration::betweenElapsed($start, $end))->toThrow(\OverflowException::class)
            ->and(fn () => Duration::between($start, $end))->toThrow(\OverflowException::class);
        return;
    }

    expect($second->applyTo($start)->getTimestamp())->toBe($start->getTimestamp() + 1)
        ->and(Duration::betweenElapsed($start, $end)->toSeconds())->toBe(86400)
        ->and(Duration::between($start, $end)->applyTo($start)->getTimestamp())->toBe($end->getTimestamp());
});

it('measures elapsed time exactly at the signed timestamp boundary', function (): void {
    $start = new \DateTimeImmutable('@' . PHP_INT_MIN);
    $last = new \DateTimeImmutable('@-1');
    $next = new \DateTimeImmutable('@0');

    expect(Duration::betweenElapsed($start, $last)->toSeconds())->toBe(PHP_INT_MAX)
        ->and(Duration::betweenElapsed($last, $start)->toSeconds())->toBe(PHP_INT_MAX)
        ->and(fn () => Duration::betweenElapsed($start, $next))->toThrow(\OverflowException::class)
        ->and(fn () => Duration::betweenElapsed($next, $start))->toThrow(\OverflowException::class);
});

it('counts skipped civil dates through the native calendar day difference', function (): void {
    $start = new \DateTimeImmutable('2011-12-29 12:00:00', new \DateTimeZone('Pacific/Apia'));
    $day = Duration::ofDays(1);

    expect($day->applyTo($start)->format('Y-m-d H:i:s'))->toBe('2011-12-31 12:00:00')
        ->and($day->toDaysFrom($start))->toBe(2)
        ->and($day->toSecondsFrom($start))->toBe(86400);
});
