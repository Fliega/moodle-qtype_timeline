<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_timeline\local;

/**
 * Axis model: parses, formats, snaps and clamps axis values.
 *
 * All positions are stored as plain numbers. Date axes use decimal years
 * (1789.5 is the start of July 1789), so tolerances and offsets read
 * naturally as years. Date and time axes use whole minutes since
 * 1970-01-01 00:00 of the proleptic Gregorian calendar, without time zones,
 * so times of day and durations stay exact. The JavaScript in
 * amd/src/axis.js mirrors the parsing and formatting rules of this class;
 * keep both in sync.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class axis {
    /** @var string Calendar axis measured in decimal years. */
    public const TYPE_DATE = 'date';
    /** @var string Calendar axis with times of day, measured in whole minutes since 1970-01-01 00:00. */
    public const TYPE_DATETIME = 'datetime';
    /** @var string Plain numeric axis with an optional unit. */
    public const TYPE_NUMERIC = 'numeric';
    /** @var string Whole-number steps such as Day 1 to Day 30. */
    public const TYPE_STEPS = 'steps';
    /** @var string No axis at all (pure causal graph). */
    public const TYPE_NONE = 'none';

    /** @var int Upper limit of major ticks so a careless interval cannot freeze the browser. */
    public const MAX_TICKS = 400;

    /** @var float Absorbs float noise when positions are compared. */
    public const EPSILON = 1e-9;

    /** @var string[] Valid axis types. */
    public const TYPES = [self::TYPE_DATE, self::TYPE_DATETIME, self::TYPE_NUMERIC, self::TYPE_STEPS, self::TYPE_NONE];

    /** @var int Minutes in a day. */
    public const DAY = 1440;

    /** @var array<string, int> Interval units of date and time axes, in minutes. Input uses the keys. */
    public const UNITS = ['w' => 10080, 'd' => 1440, 'h' => 60, 'min' => 1];

    /** @var array<string, string> Spellings accepted for each interval unit. */
    private const UNIT_ALIASES = [
        '' => 'min', 'm' => 'min', 'min' => 'min', 'mins' => 'min', 'minute' => 'min', 'minutes' => 'min',
        'h' => 'h', 'hr' => 'h', 'hrs' => 'h', 'hour' => 'h', 'hours' => 'h',
        'd' => 'd', 'day' => 'd', 'days' => 'd',
        'w' => 'w', 'wk' => 'w', 'wks' => 'w', 'week' => 'w', 'weeks' => 'w',
    ];

    /** @var int[] Readable intervals of date and time axes in minutes, used when none was given. */
    private const NICE_MINUTES = [1, 5, 10, 15, 30, 60, 120, 180, 360, 720, 1440, 2880, 10080, 20160, 40320];

    /**
     * Constructor.
     *
     * @param string $type One of the TYPE_ constants.
     * @param float $min Lower bound.
     * @param float $max Upper bound.
     * @param float $tick Major tick interval (always > 0 for real axes).
     * @param float $minortick Minor tick interval, 0 for none.
     * @param string $unit Unit suffix (numeric) or prefix (steps).
     * @param bool $snap Whether positions snap to the finest tick (step axes always use whole numbers).
     */
    public function __construct(
        /** @var string One of the TYPE_ constants. */
        public readonly string $type,
        /** @var float Lower bound. */
        public readonly float $min,
        /** @var float Upper bound. */
        public readonly float $max,
        /** @var float Major tick interval (always > 0 for real axes). */
        public readonly float $tick,
        /** @var float Minor tick interval, 0 for none. */
        public readonly float $minortick,
        /** @var string Unit suffix (numeric) or prefix (steps). */
        public readonly string $unit,
        /** @var bool Whether positions snap to the finest tick (step axes always use whole numbers). */
        public readonly bool $snap,
    ) {
    }

    /**
     * Builds the axis from a question options record.
     *
     * Invalid or missing bounds fall back to a 0 to 100 axis, so a damaged
     * question still renders instead of failing; the edit form prevents such
     * data from being saved in the first place.
     *
     * @param \stdClass $options Row of qtype_timeline_options (or form data with the same fields).
     * @return self
     */
    public static function from_options(\stdClass $options): self {
        $type = in_array($options->axistype ?? '', self::TYPES, true) ? $options->axistype : self::TYPE_NUMERIC;
        if (($options->timelinemode ?? '') === 'causal') {
            $type = self::TYPE_NONE;
        }
        $min = self::parse_value($type, (string)($options->axismin ?? '')) ?? 0.0;
        $max = self::parse_value($type, (string)($options->axismax ?? '')) ?? 100.0;
        if ($max <= $min) {
            $max = $min + 100.0;
        }
        $tick = self::parse_interval($type, (string)($options->tickinterval ?? '')) ?? 0.0;
        if ($tick <= 0 || ($max - $min) / $tick > self::MAX_TICKS) {
            $tick = $type === self::TYPE_DATETIME ? self::nice_minutes($max - $min) : self::nice_interval($max - $min);
        }
        $minor = self::parse_interval($type, (string)($options->minortickinterval ?? '')) ?? 0.0;
        if ($minor <= 0 || $minor >= $tick || ($max - $min) / $minor > self::MAX_TICKS * 10) {
            $minor = 0.0;
        }
        if ($type === self::TYPE_STEPS || $type === self::TYPE_DATETIME) {
            // Steps are whole numbers, date and time axes whole minutes.
            $tick = max(1.0, round($tick));
            $minor = $minor > 0 ? max(1.0, round($minor)) : 0.0;
            if ($minor >= $tick) {
                $minor = 0.0;
            }
        }
        return new self(
            $type,
            $min,
            $max,
            $tick,
            $minor,
            trim((string)($options->axisunit ?? '')),
            !empty($options->snaptoticks)
        );
    }

    /**
     * Builds the axis only from valid settings, as the editing form accepts them.
     *
     * @param \stdClass $options Form data or options record.
     * @return self|null Null when the mode has no axis or the bounds or the major interval are not valid.
     */
    public static function from_valid_options(\stdClass $options): ?self {
        if (!mode::has_axis(mode::clean($options->timelinemode ?? null))) {
            return null;
        }
        $type = (string)($options->axistype ?? '');
        $min = self::parse_value($type, (string)($options->axismin ?? ''));
        $max = self::parse_value($type, (string)($options->axismax ?? ''));
        $tick = self::parse_interval($type, (string)($options->tickinterval ?? ''));
        if ($min === null || $max === null || $max <= $min || !$tick || ($max - $min) / $tick > self::MAX_TICKS) {
            return null;
        }
        return self::from_options($options);
    }

    /**
     * Whether this axis is real (not the "none" placeholder of causal graphs).
     *
     * @return bool
     */
    public function has_axis(): bool {
        return $this->type !== self::TYPE_NONE;
    }

    /**
     * Parses an author-entered axis value.
     *
     * Dates accept YYYY, YYYY-MM, YYYY-MM-DD (negative years for BCE) or a
     * decimal year. Dates with times accept YYYY-MM-DD, YYYY-MM-DD HH:MM
     * (or with a T) and HH:MM for a time on the first day, 24:00 included.
     * Steps accept whole numbers only.
     *
     * @param string $type Axis type.
     * @param string $raw Raw text.
     * @return float|null Null when the text is not a valid value.
     */
    public static function parse_value(string $type, string $raw): ?float {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if ($type === self::TYPE_DATETIME) {
            return self::parse_datetime($raw);
        }
        if ($type === self::TYPE_DATE && preg_match('/^(-?\d{1,6})-(\d{1,2})(?:-(\d{1,2}))?$/', $raw, $m)) {
            $year = (int)$m[1];
            $month = (int)$m[2];
            $day = isset($m[3]) ? (int)$m[3] : 1;
            if ($month < 1 || $month > 12 || $day < 1 || $day > self::days_in_month($year, $month)) {
                return null;
            }
            return $year + ($month - 1) / 12 + ($day - 1) / (12 * self::days_in_month($year, $month));
        }
        $raw = str_replace(',', '.', $raw);
        if (!is_numeric($raw)) {
            return null;
        }
        $value = (float)$raw;
        if (!is_finite($value) || abs($value) > 1e12) {
            return null;
        }
        if ($type === self::TYPE_STEPS && floor($value) !== $value) {
            return null;
        }
        return $value;
    }

    /**
     * Parses a date with an optional time, or a time of the first day.
     *
     * @param string $raw Trimmed text.
     * @return float|null Minutes since 1970-01-01 00:00.
     */
    private static function parse_datetime(string $raw): ?float {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $raw, $m)) {
            return self::minutes_of_day((int)$m[1], (int)$m[2]);
        }
        if (!preg_match('/^(-?\d{1,6})-(\d{1,2})-(\d{1,2})(?:[T ]+(\d{1,2}):(\d{2}))?$/i', $raw, $m)) {
            return null;
        }
        [$year, $month, $day] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        if ($month < 1 || $month > 12 || $day < 1 || $day > self::days_in_month($year, $month)) {
            return null;
        }
        $time = isset($m[4]) ? self::minutes_of_day((int)$m[4], (int)$m[5]) : 0.0;
        return $time === null ? null : (float)(self::days_from_civil($year, $month, $day) * self::DAY) + $time;
    }

    /**
     * Minutes since midnight for a time of day.
     *
     * @param int $hours Hours, 24 only with 0 minutes.
     * @param int $minutes Minutes.
     * @return float|null
     */
    private static function minutes_of_day(int $hours, int $minutes): ?float {
        if ($minutes > 59 || $hours > 24 || ($hours === 24 && $minutes > 0)) {
            return null;
        }
        return (float)($hours * 60 + $minutes);
    }

    /**
     * Days between 1970-01-01 and a date of the proleptic Gregorian calendar.
     *
     * @param int $year Year (astronomical numbering).
     * @param int $month Month 1 to 12.
     * @param int $day Day of the month.
     * @return int
     */
    public static function days_from_civil(int $year, int $month, int $day): int {
        $year -= $month <= 2 ? 1 : 0;
        $era = intdiv($year >= 0 ? $year : $year - 399, 400);
        $yoe = $year - $era * 400;
        $doy = intdiv(153 * ($month + ($month > 2 ? -3 : 9)) + 2, 5) + $day - 1;
        $doe = $yoe * 365 + intdiv($yoe, 4) - intdiv($yoe, 100) + $doy;
        return $era * 146097 + $doe - 719468;
    }

    /**
     * Date of the proleptic Gregorian calendar for a number of days since 1970-01-01.
     *
     * @param int $days Days.
     * @return int[] Year, month and day.
     */
    public static function civil_from_days(int $days): array {
        $days += 719468;
        $era = intdiv($days >= 0 ? $days : $days - 146096, 146097);
        $doe = $days - $era * 146097;
        $yoe = intdiv($doe - intdiv($doe, 1460) + intdiv($doe, 36524) - intdiv($doe, 146096), 365);
        $doy = $doe - (365 * $yoe + intdiv($yoe, 4) - intdiv($yoe, 100));
        $mp = intdiv(5 * $doy + 2, 153);
        $day = $doy - intdiv(153 * $mp + 2, 5) + 1;
        $month = $mp < 10 ? $mp + 3 : $mp - 9;
        return [$yoe + $era * 400 + ($month <= 2 ? 1 : 0), $month, $day];
    }

    /**
     * Parses a tick interval or tolerance (a positive or zero number).
     *
     * Date and time axes take a unit (15 min, 2 h, 1 d, 1 w; minutes without one) and
     * need whole minutes. Other axes take a plain number.
     *
     * @param string $type Axis type.
     * @param string $raw Raw text.
     * @return float|null
     */
    public static function parse_interval(string $type, string $raw): ?float {
        $raw = str_replace(',', '.', trim($raw));
        if ($type === self::TYPE_DATETIME) {
            if (!preg_match('/^(\d+(?:\.\d+)?)\s*([a-z]*)$/i', $raw, $m) || !isset(self::UNIT_ALIASES[strtolower($m[2])])) {
                return null;
            }
            $minutes = (float)$m[1] * self::UNITS[self::UNIT_ALIASES[strtolower($m[2])]];
            return abs($minutes - round($minutes)) < 1e-6 && $minutes < 1e12 ? round($minutes) : null;
        }
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }
        $value = (float)$raw;
        return ($value >= 0 && is_finite($value) && $value < 1e12) ? $value : null;
    }

    /**
     * Number of days in a month of the proleptic Gregorian calendar.
     *
     * @param int $year Year (astronomical numbering).
     * @param int $month Month 1 to 12.
     * @return int
     */
    public static function days_in_month(int $year, int $month): int {
        if ($month === 2) {
            $leap = ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
            return $leap ? 29 : 28;
        }
        return in_array($month, [4, 6, 9, 11], true) ? 30 : 31;
    }

    /**
     * Picks a readable tick interval (1, 2 or 5 times a power of ten) for a range.
     *
     * @param float $range Axis range.
     * @return float
     */
    public static function nice_interval(float $range): float {
        if ($range <= 0) {
            return 1.0;
        }
        $raw = $range / 10;
        $power = 10 ** floor(log10($raw));
        foreach ([1, 2, 5, 10] as $factor) {
            if ($factor * $power >= $raw) {
                return $factor * $power;
            }
        }
        return 10 * $power;
    }

    /**
     * Picks a readable interval of a date and time axis for a range in minutes.
     *
     * @param float $range Axis range in minutes.
     * @return float
     */
    public static function nice_minutes(float $range): float {
        foreach (self::NICE_MINUTES as $minutes) {
            if ($minutes * 10 >= $range) {
                return (float)$minutes;
            }
        }
        return 10080 * ceil($range / 10080 / 10);
    }

    /**
     * Formats an interval of a date and time axis for an author field, such as "90 min" or "2 h".
     *
     * @param float $minutes Interval in minutes.
     * @return string
     */
    public static function format_interval(float $minutes): string {
        $minutes = (int)round(abs($minutes));
        foreach (self::UNITS as $unit => $size) {
            if ($minutes >= $size && $minutes % $size === 0) {
                return ($minutes / $size) . ' ' . $unit;
            }
        }
        return '0';
    }

    /**
     * Formats an interval or tolerance of this axis for an author field.
     *
     * @param float $value Interval.
     * @return string
     */
    public function format_distance_input(float $value): string {
        return $this->type === self::TYPE_DATETIME ? self::format_interval($value) : self::format_number($value, 6);
    }

    /**
     * Whether values on this axis are whole numbers (steps, or minutes).
     *
     * @return bool
     */
    public function is_whole(): bool {
        return $this->type === self::TYPE_STEPS || $this->type === self::TYPE_DATETIME;
    }

    /**
     * Whether a date and time axis lies within the first day, so values show as times only.
     *
     * @return bool
     */
    public function is_time_only(): bool {
        return $this->type === self::TYPE_DATETIME && $this->min >= 0 && $this->max <= self::DAY;
    }

    /**
     * Whether values on a date and time axis show their time of day.
     *
     * Not when the axis starts at midnight and moves in whole days.
     *
     * @return bool
     */
    public function shows_time(): bool {
        return fmod($this->snap_step(), self::DAY) != 0 || fmod($this->min, self::DAY) != 0;
    }

    /**
     * The finest step positions snap to.
     *
     * @return float
     */
    public function snap_step(): float {
        return $this->minortick > 0 ? $this->minortick : $this->tick;
    }

    /**
     * Clamps a value into the axis range and applies snapping.
     *
     * @param float $value Raw value.
     * @return float
     */
    public function normalise(float $value): float {
        $value = max($this->min, min($this->max, $value));
        if ($this->snap && $this->has_axis()) {
            $step = $this->is_whole() ? max(1.0, $this->snap_step()) : $this->snap_step();
            $value = $this->min + round(($value - $this->min) / $step) * $step;
            $value = max($this->min, min($this->max, $value));
        } else if ($this->is_whole()) {
            // Steps and minutes are always whole numbers, even without snapping to ticks.
            $value = max($this->min, min($this->max, round($value)));
        }
        return round($value, 6);
    }

    /**
     * The position nearest to a value on which a card can land.
     *
     * The end of the axis counts too: a position rounded past the last tick is clamped to it.
     *
     * @param float $value Axis value.
     * @return float
     */
    public function nearest_reachable(float $value): float {
        $snapped = $this->normalise($value);
        $end = $this->normalise($this->max);
        return abs($end - $value) < abs($snapped - $value) ? $end : $snapped;
    }

    /**
     * The value distances are measured from when a card is graded.
     *
     * This is the target. If snapping keeps every card out of the tolerance window, it is the nearest reachable position.
     *
     * @param float $target Target.
     * @param float $tolerance Tolerance.
     * @return float
     */
    public function grading_target(float $target, float $tolerance): float {
        $nearest = $this->nearest_reachable($target);
        return abs($nearest - $target) <= $tolerance + self::EPSILON ? $target : $nearest;
    }

    /**
     * The value that stands for the target in a right answer. It earns full credit after snapping.
     *
     * @param float $target Target.
     * @param float $tolerance Tolerance.
     * @return float
     */
    public function answer_value(float $target, float $tolerance): float {
        return abs($this->normalise($target) - $target) <= $tolerance + self::EPSILON
            ? $target : $this->nearest_reachable($target);
    }

    /**
     * Whether an author can expect a card to reach its target.
     *
     * Rounded intervals such as 0.083333 years for a month miss their targets by a hair, which is not worth an error.
     *
     * @param float $target Target.
     * @param float $tolerance Tolerance.
     * @return bool
     */
    public function is_reachable(float $target, float $tolerance): bool {
        $slack = max(self::EPSILON, 0.02 * $this->snap_step());
        return !$this->has_axis() || abs($this->nearest_reachable($target) - $target) <= $tolerance + $slack;
    }

    /**
     * The nearest position a card can land on, and the tolerance that would make a target reachable.
     *
     * Used in the messages about unreachable targets. The tolerance is rounded up, so it is always enough.
     *
     * @param float $target Target.
     * @return array Formatted values, keys nearest and tolerance.
     */
    public function reachable_hint(float $target): array {
        $nearest = $this->nearest_reachable($target);
        return [
            'nearest' => $this->format_input($nearest),
            'tolerance' => $this->type === self::TYPE_DATETIME ? self::format_interval(ceil(abs($nearest - $target) - 1e-6))
                : self::format_number(ceil(abs($nearest - $target) * 1000 - 1e-6) / 1000, 3),
        ];
    }

    /**
     * Number of decimals worth showing for values on this axis.
     *
     * @return int
     */
    public function decimals(): int {
        if ($this->is_whole()) {
            return 0;
        }
        $step = $this->snap_step();
        for ($decimals = 0; $decimals <= 3; $decimals++) {
            if (abs(round($step, $decimals) - $step) < 1e-9 && abs(round($this->min, $decimals) - $this->min) < 1e-9) {
                return $decimals;
            }
        }
        if ($step >= 1) {
            return 0;
        }
        return (int)min(6, ceil(-log10($step) - 1e-9));
    }

    /**
     * Formats a value for display.
     *
     * @param float $value Axis value.
     * @return string
     */
    public function format_value(float $value): string {
        switch ($this->type) {
            case self::TYPE_DATE:
                return self::format_date($value, $this->snap_step() < 1);
            case self::TYPE_DATETIME:
                return self::format_datetime($value, $this->shows_time(), $this->is_time_only());
            case self::TYPE_STEPS:
                $n = (string)(int)round($value);
                return $this->unit === '' ? $n : $this->unit . ' ' . $n;
            default:
                $text = self::format_number($value, $this->decimals());
                return $this->unit === '' ? $text : $text . ' ' . $this->unit;
        }
    }

    /**
     * Formats a value as it should appear in an author input (no unit, ISO dates).
     *
     * The text always reads back as the same value, so editing a question never moves a target.
     *
     * @param float $value Axis value.
     * @return string
     */
    public function format_input(float $value): string {
        if ($this->type === self::TYPE_STEPS) {
            return (string)(int)round($value);
        }
        if ($this->type === self::TYPE_DATETIME) {
            $minutes = round($value);
            return self::format_datetime($minutes, $this->shows_time() || fmod($minutes, self::DAY) != 0, $this->is_time_only());
        }
        $texts = $this->type === self::TYPE_DATE
            ? [self::format_date($value, $this->snap_step() < 1, false), self::format_date($value, true, false)]
            : [self::format_number($value, $this->decimals())];
        foreach ($texts as $text) {
            $parsed = self::parse_value($this->type, $text);
            if ($parsed !== null && abs($parsed - $value) <= 1e-6) {
                return $text;
            }
        }
        return self::format_number($value, 6);
    }

    /**
     * Formats a signed difference for review feedback.
     *
     * @param float $delta Student value minus target value.
     * @return string Such as "+12 years".
     */
    public function format_delta(float $delta): string {
        $sign = $delta > 0 ? '+' : ($delta < 0 ? '-' : '');
        $abs = abs($delta);
        switch ($this->type) {
            case self::TYPE_DATE:
                $text = self::format_number($abs, $abs < 1 ? 2 : ($abs < 10 ? 1 : 0));
                return get_string($text === '1' ? 'deltayear' : 'deltayears', 'qtype_timeline', $sign . $text);
            case self::TYPE_DATETIME:
                return $sign . self::format_duration($abs);
            case self::TYPE_STEPS:
                $text = (string)(int)round($abs);
                return get_string($text === '1' ? 'deltastep' : 'deltasteps', 'qtype_timeline', $sign . $text);
            default:
                $text = $sign . self::format_number($abs, max(1, $this->decimals()));
                return $this->unit === '' ? $text : $text . ' ' . $this->unit;
        }
    }

    /**
     * Formats a number with at most the given decimals and no trailing zeros.
     *
     * @param float $value Number.
     * @param int $decimals Maximum decimals.
     * @return string
     */
    public static function format_number(float $value, int $decimals): string {
        $text = number_format($value, $decimals, '.', '');
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        return $text === '-0' ? '0' : $text;
    }

    /**
     * Formats a decimal year.
     *
     * @param float $value Decimal year.
     * @param bool $withday Whether to show month and day.
     * @param bool $display True for display (BCE suffix), false for ISO input form.
     * @return string
     */
    public static function format_date(float $value, bool $withday, bool $display = true): string {
        // A small epsilon keeps 1789.99999 from showing as Dec 31 because of float noise.
        $year = (int)floor($value + 1e-7);
        if (!$withday) {
            $year = (int)round($value);
            if ($display && $year < 0) {
                return get_string('yearbce', 'qtype_timeline', -$year);
            }
            return (string)$year;
        }
        $frac = max(0.0, $value - $year) * 12;
        $month = min(12, (int)floor($frac + 1e-7) + 1);
        $dim = self::days_in_month($year, $month);
        $day = min($dim, (int)floor(($frac - ($month - 1)) * $dim + 1e-4) + 1);
        $iso = sprintf('%s%04d-%02d-%02d', $year < 0 ? '-' : '', abs($year), $month, $day);
        return $iso;
    }

    /**
     * Formats minutes since 1970-01-01 00:00.
     *
     * @param float $value Minutes.
     * @param bool $withtime Whether to show the time of day.
     * @param bool $timeonly Whether to show the time only (values within the first day, 24:00 included).
     * @return string Such as 2026-03-01 08:30 or 08:30.
     */
    public static function format_datetime(float $value, bool $withtime, bool $timeonly = false): string {
        $minutes = (int)round($value);
        if ($timeonly && $minutes >= 0 && $minutes <= self::DAY) {
            return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        $days = intdiv($minutes, self::DAY) - ($minutes < 0 && $minutes % self::DAY !== 0 ? 1 : 0);
        $time = $minutes - $days * self::DAY;
        [$year, $month, $day] = self::civil_from_days($days);
        $text = sprintf('%s%04d-%02d-%02d', $year < 0 ? '-' : '', abs($year), $month, $day);
        return $withtime ? $text . sprintf(' %02d:%02d', intdiv($time, 60), $time % 60) : $text;
    }

    /**
     * Formats a length of time for people, such as "1 d 2 h 30 min".
     *
     * @param float $minutes Minutes, 0 or more.
     * @return string
     */
    public static function format_duration(float $minutes): string {
        $left = (int)round(abs($minutes));
        $parts = [];
        foreach (['d' => 'unitday', 'h' => 'unithour', 'min' => 'unitminute'] as $unit => $string) {
            $count = intdiv($left, self::UNITS[$unit]);
            $left -= $count * self::UNITS[$unit];
            if ($count > 0) {
                $parts[] = get_string($string, 'qtype_timeline', $count);
            }
        }
        return $parts ? implode(' ', $parts) : get_string('unitminute', 'qtype_timeline', 0);
    }

    /**
     * Data for the JavaScript canvas.
     *
     * @return array
     */
    public function export_for_js(): array {
        return [
            'type' => $this->type,
            'min' => $this->min,
            'max' => $this->max,
            'tick' => $this->tick,
            'minortick' => $this->minortick,
            'unit' => $this->unit,
            'snap' => $this->snap,
        ];
    }
}
