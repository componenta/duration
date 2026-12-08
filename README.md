# Componenta Duration

Immutable ISO 8601 duration value object with calendar-aware and fixed-duration operations.

Use it when application code needs a typed duration instead of passing raw seconds or raw ISO strings.

## Installation

```bash
composer require componenta/duration
```

## Related Packages

This package is standalone.

| Package | Why it may be used nearby |
|---|---|
| `componenta/clock` | Provides reference dates for calendar-aware comparisons. |
| `componenta/config` | Can store ISO 8601 durations that are converted to `Duration`. |
| `componenta/validation` | Can validate user strings before creating the value object. |

## Usage

```php
use Componenta\Stdlib\Duration;

$duration = Duration::fromISO8601('PT90S');

$duration->toISO8601(); // "PT1M30S"
$duration->toSeconds(); // 90
$duration->normalized()->humanize(); // "1 minute, 30 seconds"
```

Factories are available for common units:

```php
Duration::ofDays(2);
Duration::ofHours(6);
Duration::fromSeconds(3600);
Duration::between($start, $end);
```

## Calendar Components

Years, months and days are calendar components. They are not converted to seconds without a reference date because their exact length depends on the calendar.

```php
$duration = Duration::ofMonths(1);

$duration->hasCalendarComponents(); // true
$duration->isFixed();               // false
$duration->toSeconds();             // throws RuntimeException
$duration->toSecondsFrom(new DateTimeImmutable('2026-01-01'));
```

Standalone weeks are expanded to calendar days. Clock components normalize only to hours, never to days: PT24H and P1D are distinct across DST. For elapsed whole days use fromSeconds() or ofHours().

## Upgrading from 1.x

Version 2 treats `P1D` as a calendar day. When an existing configuration field
stores an elapsed 24-hour timeout, use `PT24H`. Keep `P1D` in fields that describe
a civil date. `fromSeconds(86400)` now serializes as `PT24H` in ISO and JSON.

Convert mixed week and day inputs such as `P1W2D` to `P9D` for a calendar interval or `PT216H` for a fixed timeout. Use `toSecondsFrom()` and `compareToFrom()` for calendar values with a reference date.

## Arithmetic

`Duration` supports immutable arithmetic:

- `add`
- `subtract`
- `subtractClamped`
- `multiply`
- `divideBy`
- `sum`
- `min`
- `max`

Use `compareTo()` only for comparable durations. Calendar-aware comparison is available through `compareToFrom()` with a reference date.

## Conversion

The object can convert to:

- ISO 8601 string
- `DateInterval`
- dense array through `toArray()`
- sparse array through `toSparseArray()`
- custom string through `format()`
- JSON through `jsonSerialize()`

`applyTo()` adds the duration to a `DateTimeInterface` and returns a `DateTimeImmutable`.

## Supported Format

The parser supports integer ISO 8601 components: `P[n]Y[n]M[n]DT[n]H[n]M[n]S` or standalone `P[n]W`.

Fractional components such as `PT1.5S` are rejected, including fractional DateInterval imports and elapsed intervals. `validate()` uses the same range checks as construction.

Relative DateInterval expressions (such as `next monday`) are rejected. Calendar components are applied before fixed elapsed seconds; reference microseconds are preserved.

Calendar application rejects durations whose conservative maximum nominal length (366 days/year, 31 days/month plus civil-time headroom) would exceed the platform timestamp range; this avoids silent native date arithmetic wraparound. Extremely large structural components may be represented but not applied to a date.

Operations that convert dates to native Unix timestamps throw `OverflowException`
when a timestamp or elapsed length falls outside the platform integer range.
`toDaysFrom()` uses the native calendar day difference and can count a skipped
civil date in transitions such as Pacific/Apia in December 2011.

`between()` calculates the absolute calendar difference from the chronologically earlier endpoint. The order of the arguments does not affect the result. `betweenElapsed()` instead measures whole elapsed seconds.

`between()` uses the earlier instant's timezone for calendar components and computes the remaining clock time from the calendar-adjusted reference as elapsed seconds. If the calendar prefix overshoots, it returns a purely elapsed duration. Applying the result to the earlier instant reproduces the later instant, including across DST, for supported whole-second differences.
