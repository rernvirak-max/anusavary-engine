<?php

namespace App\Support;

use App\Enums\DatePrecision;
use App\Enums\DateSource;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class PhotoDate
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{taken_start: ?string, taken_end: ?string, date_precision: string, date_approximate: bool, date_label: string, date_source: string}
     */
    public static function fromInput(array $input, DateSource $source = DateSource::Manual): array
    {
        $precision = DatePrecision::tryFrom((string) ($input['date_precision'] ?? DatePrecision::Unknown->value))
            ?? DatePrecision::Unknown;
        $approximate = (bool) ($input['date_approximate'] ?? false);

        if ($precision === DatePrecision::Circa) {
            $approximate = true;
        }

        if ($approximate && in_array($precision, [DatePrecision::Year, DatePrecision::Unknown], true)) {
            $precision = DatePrecision::Circa;
        }

        return match ($precision) {
            DatePrecision::Day => self::day($input, $source),
            DatePrecision::Month => self::month($input, $source),
            DatePrecision::Year => self::year($input, $source, false),
            DatePrecision::Circa => self::year($input, $source, true),
            DatePrecision::Decade => self::decade($input, $source),
            DatePrecision::Unknown => self::unknown($input, $source),
        };
    }

    /**
     * @return array{taken_start: string, taken_end: string, date_precision: string, date_approximate: bool, date_label: string, date_source: string}
     */
    public static function fromExifDay(CarbonImmutable $date): array
    {
        return [
            'taken_start' => $date->toDateString(),
            'taken_end' => $date->toDateString(),
            'date_precision' => DatePrecision::Day->value,
            'date_approximate' => false,
            'date_label' => $date->format('j M Y'),
            'date_source' => DateSource::Exif->value,
        ];
    }

    public static function unknown(array $input = [], DateSource $source = DateSource::None): array
    {
        return [
            'taken_start' => null,
            'taken_end' => null,
            'date_precision' => DatePrecision::Unknown->value,
            'date_approximate' => false,
            'date_label' => self::labelFromInput($input, 'Unknown date'),
            'date_source' => $source === DateSource::Manual ? DateSource::Manual->value : DateSource::None->value,
        ];
    }

    public static function labelFor(?string $precision, bool $approximate, ?string $start, ?string $storedLabel = null): string
    {
        if (filled($storedLabel)) {
            return $storedLabel;
        }

        if ($precision === null || $precision === DatePrecision::Unknown->value || $start === null) {
            return 'Unknown date';
        }

        $date = CarbonImmutable::parse($start);

        return match ($precision) {
            DatePrecision::Day->value => $date->format('j M Y'),
            DatePrecision::Month->value => $date->format('M Y'),
            DatePrecision::Year->value => $date->format('Y'),
            DatePrecision::Circa->value => 'around '.$date->addYear()->format('Y'),
            DatePrecision::Decade->value => $date->format('Y').'s',
            default => 'Unknown date',
        };
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function day(array $input, DateSource $source): array
    {
        $date = self::parseDay($input);

        return [
            'taken_start' => $date->toDateString(),
            'taken_end' => $date->toDateString(),
            'date_precision' => DatePrecision::Day->value,
            'date_approximate' => false,
            'date_label' => self::labelFromInput($input, $date->format('j M Y')),
            'date_source' => $source->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function month(array $input, DateSource $source): array
    {
        $year = self::yearValue($input);
        $month = (int) ($input['month'] ?? 0);

        if ($month < 1 || $month > 12) {
            throw ValidationException::withMessages(['month' => ['Enter a month from 1 to 12.']]);
        }

        $start = CarbonImmutable::create($year, $month, 1);

        return [
            'taken_start' => $start->toDateString(),
            'taken_end' => $start->endOfMonth()->toDateString(),
            'date_precision' => DatePrecision::Month->value,
            'date_approximate' => false,
            'date_label' => self::labelFromInput($input, $start->format('M Y')),
            'date_source' => $source->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function year(array $input, DateSource $source, bool $approximate): array
    {
        $year = self::yearValue($input);
        $startYear = $approximate ? $year - 1 : $year;
        $endYear = $approximate ? $year + 1 : $year;

        return [
            'taken_start' => sprintf('%04d-01-01', $startYear),
            'taken_end' => sprintf('%04d-12-31', $endYear),
            'date_precision' => $approximate ? DatePrecision::Circa->value : DatePrecision::Year->value,
            'date_approximate' => $approximate,
            'date_label' => self::labelFromInput($input, $approximate ? 'around '.$year : (string) $year),
            'date_source' => $source->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function decade(array $input, DateSource $source): array
    {
        $year = self::yearValue($input);
        $decade = intdiv($year, 10) * 10;

        return [
            'taken_start' => sprintf('%04d-01-01', $decade),
            'taken_end' => sprintf('%04d-12-31', $decade + 9),
            'date_precision' => DatePrecision::Decade->value,
            'date_approximate' => false,
            'date_label' => self::labelFromInput($input, $decade.'s'),
            'date_source' => $source->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function parseDay(array $input): CarbonImmutable
    {
        if (! empty($input['date'])) {
            return CarbonImmutable::parse((string) $input['date'])->startOfDay();
        }

        if (! empty($input['taken_start']) && empty($input['year'])) {
            return CarbonImmutable::parse((string) $input['taken_start'])->startOfDay();
        }

        $year = self::yearValue($input);
        $month = (int) ($input['month'] ?? 0);
        $day = (int) ($input['day'] ?? 0);

        if (! checkdate($month, $day, $year)) {
            throw ValidationException::withMessages(['date' => ['Enter a valid day, month, and year.']]);
        }

        return CarbonImmutable::create($year, $month, $day);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function yearValue(array $input): int
    {
        if (isset($input['year']) && $input['year'] !== '') {
            $year = (int) $input['year'];
        } elseif (! empty($input['decade'])) {
            $year = (int) preg_replace('/\D+/', '', (string) $input['decade']);
        } elseif (! empty($input['taken_start'])) {
            $year = (int) CarbonImmutable::parse((string) $input['taken_start'])->format('Y');
        } else {
            throw ValidationException::withMessages(['year' => ['Enter a year.']]);
        }

        if ($year < 1850 || $year > (int) now()->format('Y') + 1) {
            throw ValidationException::withMessages(['year' => ['Enter a year from 1850 onwards.']]);
        }

        return $year;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function labelFromInput(array $input, string $fallback): string
    {
        if (isset($input['date_label']) && is_string($input['date_label']) && trim($input['date_label']) !== '') {
            return trim($input['date_label']);
        }

        return $fallback;
    }
}
