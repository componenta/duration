<?php

declare(strict_types=1);

use Componenta\Stdlib\Duration;

it('keeps componentwise and elapsed time arithmetic distinct', function (): void {
    $minute = Duration::ofMinutes(1);
    $seconds = Duration::ofSeconds(30);
    $mixed = Duration::of(minutes: 1, seconds: 30);

    expect($minute->subtract($seconds)->toSeconds())->toBe(30)
        ->and(fn () => $minute->subtractComponents($seconds))->toThrow(InvalidArgumentException::class)
        ->and($minute->subtractClamped($seconds)->toSparseArray())->toBe(['minutes' => 1])
        ->and(fn () => $seconds->subtract($minute))->toThrow(InvalidArgumentException::class)
        ->and($mixed->divideBy(2)->toSeconds())->toBe(45)
        ->and($mixed->divideByComponents(2)->toSeconds())->toBe(15)
        ->and($mixed->multiply(2)->toSeconds())->toBe(180)
        ->and($mixed->multiply(0)->isZero())->toBeTrue()
        ->and($minute->equivalentTo(Duration::ofSeconds(60)))->toBeTrue()
        ->and($minute->equals(Duration::ofSeconds(60)))->toBeFalse();
});

it('preserves calendar components in sums and requires an anchor for their comparison', function (): void {
    $month = Duration::ofMonths(1);
    $days = Duration::ofDays(30);
    $values = static function () use ($month): iterable {
        yield $month;
        yield Duration::of(months: 2, days: 4);
    };

    expect($month->isComparable($days))->toBeFalse()
        ->and(fn () => $month->divideBy(2))->toThrow(RuntimeException::class)
        ->and($month->compareToFrom(new DateTimeImmutable('2024-02-01T00:00:00Z'), $days))->toBe(-1)
        ->and($month->compareToFrom(new DateTimeImmutable('2024-07-01T00:00:00Z'), $days))->toBe(1)
        ->and(Duration::sum($values())->toSparseArray())->toBe(['months' => 3, 'days' => 4])
        ->and(Duration::sum([])->isZero())->toBeTrue()
        ->and(fn () => Duration::sum([$month, 'P1M']))->toThrow(InvalidArgumentException::class);
});

it('keeps fixed range boundaries and distinct human and JSON representations', function (): void {
    $start = Duration::ofSeconds(15);
    $middle = Duration::of(minutes: 1, seconds: 5);
    $end = Duration::ofMinutes(2);

    expect($middle->isBetween($start, $end, inclusive: false))->toBeTrue()
        ->and($start->isBetween($start, $end))->toBeTrue()
        ->and($start->isBetween($start, $end, inclusive: false))->toBeFalse()
        ->and(fn () => $middle->isBetween($end, $start))->toThrow(InvalidArgumentException::class)
        ->and(Duration::min($middle, $start))->toBe($start)
        ->and(Duration::max($middle, $end))->toBe($end)
        ->and($middle->humanize())->toBe('1 minute, 5 seconds')
        ->and($middle->humanize(short: true))->toBe('1m 5s')
        ->and($middle->format('%H:%I:%S'))->toBe('00:01:05')
        ->and(json_decode(json_encode($middle, JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR))->toBe([
            'iso8601' => 'PT1M5S',
            'components' => ['years' => 0, 'months' => 0, 'days' => 0, 'hours' => 0, 'minutes' => 1, 'seconds' => 5],
        ])
        ->and(Duration::zero()->humanize(short: true))->toBe('0s');
});

it('rejects invalid factors divisors and overflows across the public arithmetic methods', function (): void {
    $duration = Duration::ofSeconds(PHP_INT_MAX);

    expect(fn () => $duration->divideBy(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $duration->divideByComponents(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $duration->multiply(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $duration->multiply(2))->toThrow(OverflowException::class)
        ->and(fn () => $duration->add(Duration::ofSeconds(1)))->toThrow(OverflowException::class);
});