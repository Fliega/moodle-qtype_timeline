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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(axis::class)]
/**
 * Tests for the axis model.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\axis
 */
final class axis_test extends \advanced_testcase {
    /**
     * Values for parse_value().
     *
     * @return array
     */
    public static function parse_provider(): array {
        return [
            'year' => ['date', '1789', 1789.0],
            'bce year' => ['date', '-500', -500.0],
            'month' => ['date', '1789-07', 1789.5],
            'day' => ['date', '1789-07-14', 1789 + 6 / 12 + 13 / 372],
            'invalid day' => ['date', '1789-02-30', null],
            'invalid month' => ['date', '1789-13', null],
            'numeric' => ['numeric', '37.5', 37.5],
            'numeric comma' => ['numeric', '37,5', 37.5],
            'numeric text' => ['numeric', 'abc', null],
            'steps whole' => ['steps', '12', 12.0],
            'steps fraction' => ['steps', '1.5', null],
            'empty' => ['numeric', '', null],
            'too large' => ['numeric', '1e20', null],
            'time of day' => ['datetime', '08:30', 510.0],
            'end of day' => ['datetime', '24:00', 1440.0],
            'time too late' => ['datetime', '24:01', null],
            'minutes too large' => ['datetime', '8:60', null],
            'epoch' => ['datetime', '1970-01-01', 0.0],
            'date and time' => ['datetime', '2026-03-01 08:30', 29538720.0 + 510],
            'date with T' => ['datetime', '2026-03-01T08:30', 29538720.0 + 510],
            'before epoch' => ['datetime', '1969-12-31 23:59', -1.0],
            'leap day' => ['datetime', '2024-02-29', 28486080.0],
            'no leap day' => ['datetime', '2023-02-29', null],
            'datetime number' => ['datetime', '510', null],
        ];
    }

    /**
     * Parsing author values.
     *
     * @param string $type Axis type.
     * @param string $raw Input.
     * @param float|null $expected Expected value.
     * @dataProvider parse_provider
     */
    #[DataProvider('parse_provider')]
    public function test_parse_value(string $type, string $raw, ?float $expected): void {
        $value = axis::parse_value($type, $raw);
        if ($expected === null) {
            $this->assertNull($value);
        } else {
            $this->assertEqualsWithDelta($expected, $value, 1e-9);
        }
    }

    /**
     * Building, snapping and formatting.
     */
    public function test_from_options_normalise_and_format(): void {
        $this->resetAfterTest();
        $axis = axis::from_options((object)['timelinemode' => 'scale', 'axistype' => 'date', 'axismin' => '1700',
            'axismax' => '1900', 'tickinterval' => '20', 'minortickinterval' => '5', 'snaptoticks' => 1]);
        $this->assertEquals(1700.0, $axis->min);
        $this->assertEquals(5.0, $axis->snap_step());
        $this->assertEquals(1790.0, $axis->normalise(1788.4));
        $this->assertEquals(1900.0, $axis->normalise(2500));
        $this->assertSame('1790', $axis->format_value(1790));
        $this->assertSame('+12 years', $axis->format_delta(12));
        $this->assertSame('-1 year', $axis->format_delta(-1));
        $this->assertSame('500 BCE', $axis->format_value(-500));

        $fine = axis::from_options((object)['axistype' => 'date', 'axismin' => '1789', 'axismax' => '1790',
            'tickinterval' => '0.25', 'minortickinterval' => '', 'snaptoticks' => 0]);
        $this->assertSame('1789-07-14', $fine->format_value(axis::parse_value('date', '1789-07-14')));
        $this->assertSame('1789-07-14', $fine->format_input(axis::parse_value('date', '1789-07-14')));

        $numeric = axis::from_options((object)['axistype' => 'numeric', 'axismin' => '0', 'axismax' => '100',
            'tickinterval' => '10', 'minortickinterval' => '0.5', 'axisunit' => '°C', 'snaptoticks' => 1]);
        $this->assertSame('37.5 °C', $numeric->format_value(37.5));
        $this->assertSame('+2.5 °C', $numeric->format_delta(2.5));
        $this->assertEquals(37.5, $numeric->normalise(37.6));

        $steps = axis::from_options((object)['axistype' => 'steps', 'axismin' => '1', 'axismax' => '30',
            'tickinterval' => '5', 'axisunit' => 'Day', 'snaptoticks' => 0]);
        $this->assertFalse($steps->snap);
        $this->assertSame('Day 12', $steps->format_value(12));
        $this->assertEquals(12.0, $steps->normalise(11.6));
        $this->assertSame('+3 steps', $steps->format_delta(3));
    }

    /**
     * Damaged or missing settings fall back to a usable axis.
     */
    public function test_fallbacks(): void {
        $axis = axis::from_options((object)['axistype' => 'numeric', 'axismin' => 'x', 'axismax' => '', 'tickinterval' => '0']);
        $this->assertEquals(0.0, $axis->min);
        $this->assertEquals(100.0, $axis->max);
        $this->assertEquals(10.0, $axis->tick);
        $causal = axis::from_options((object)['timelinemode' => 'causal', 'axistype' => 'date']);
        $this->assertFalse($causal->has_axis());
        $this->assertEquals(2.0, axis::nice_interval(15));
        $this->assertEquals(29, axis::days_in_month(2000, 2));
        $this->assertEquals(28, axis::days_in_month(1900, 2));
    }

    /**
     * A target between two ticks is unreachable when its tolerance is smaller than the gap to the nearest tick.
     */
    public function test_reachable_targets(): void {
        $axis = axis::from_options((object)['axistype' => 'date', 'axismin' => '1700', 'axismax' => '1900',
            'tickinterval' => '20', 'minortickinterval' => '10', 'snaptoticks' => 1]);
        $this->assertEquals(1780.0, $axis->nearest_reachable(1776));
        $this->assertFalse($axis->is_reachable(1776, 0));
        $this->assertFalse($axis->is_reachable(1776, 2));
        $this->assertTrue($axis->is_reachable(1776, 4));
        $this->assertTrue($axis->is_reachable(1780, 0));
        $this->assertEquals(1780.0, $axis->grading_target(1776, 2));
        $this->assertEquals(1776.0, $axis->grading_target(1776, 4));
        $this->assertEquals(1780.0, $axis->answer_value(1776, 2));
        $this->assertEquals(1776.0, $axis->answer_value(1776, 4));

        // The end of the axis is reachable when rounding past the last tick clamps to it.
        $odd = axis::from_options((object)['axistype' => 'numeric', 'axismin' => '0', 'axismax' => '100',
            'tickinterval' => '8', 'snaptoticks' => 1]);
        $this->assertEquals(100.0, $odd->nearest_reachable(99));
        $this->assertTrue($odd->is_reachable(100, 0));
        $this->assertFalse($odd->is_reachable(95, 0));

        // Without snapping every value is reachable.
        $free = axis::from_options((object)['axistype' => 'date', 'axismin' => '1700', 'axismax' => '1900',
            'tickinterval' => '20', 'minortickinterval' => '10', 'snaptoticks' => 0]);
        $this->assertTrue($free->is_reachable(1776, 0));
        $this->assertEquals(1776.0, $free->grading_target(1776, 0));
        $causal = axis::from_options((object)['timelinemode' => 'causal']);
        $this->assertTrue($causal->is_reachable(5, 0));
    }

    /**
     * Day numbers match the calendar both ways, far from the epoch too.
     */
    public function test_civil_days(): void {
        $this->assertSame(0, axis::days_from_civil(1970, 1, 1));
        $this->assertSame(-719468, axis::days_from_civil(0, 3, 1));
        $this->assertSame(20513, axis::days_from_civil(2026, 3, 1));
        foreach ([[-44, 3, 15], [1, 1, 1], [1600, 2, 29], [1969, 12, 31], [2000, 2, 29], [2100, 3, 1], [9999, 12, 31]] as $date) {
            $this->assertSame($date, axis::civil_from_days(axis::days_from_civil(...$date)));
        }
    }

    /**
     * Intervals of date and time axes take units and must be whole minutes.
     */
    public function test_datetime_intervals(): void {
        $this->assertEquals(15.0, axis::parse_interval('datetime', '15'));
        $this->assertEquals(15.0, axis::parse_interval('datetime', '15 min'));
        $this->assertEquals(90.0, axis::parse_interval('datetime', '1.5 h'));
        $this->assertEquals(90.0, axis::parse_interval('datetime', '1,5 hours'));
        $this->assertEquals(1440.0, axis::parse_interval('datetime', '1d'));
        $this->assertEquals(20160.0, axis::parse_interval('datetime', '2 Weeks'));
        $this->assertNull(axis::parse_interval('datetime', '0.5'));
        $this->assertNull(axis::parse_interval('datetime', '2 years'));
        $this->assertNull(axis::parse_interval('datetime', '-1 h'));
        $this->assertSame('90 min', axis::format_interval(90));
        $this->assertSame('2 h', axis::format_interval(120));
        $this->assertSame('1 d', axis::format_interval(1440));
        $this->assertSame('2 w', axis::format_interval(20160));
        $this->assertSame('0', axis::format_interval(0));
        // A number without a unit stays a plain number on other axes.
        $this->assertEquals(1.5, axis::parse_interval('numeric', '1.5'));
        $this->assertNull(axis::parse_interval('numeric', '2 h'));
    }

    /**
     * A day schedule shows times, a longer axis dates and times, a daily one dates only.
     */
    public function test_datetime_axis(): void {
        $this->resetAfterTest();
        $day = axis::from_options((object)['axistype' => 'datetime', 'axismin' => '08:00', 'axismax' => '18:00',
            'tickinterval' => '1 h', 'minortickinterval' => '15 min', 'snaptoticks' => 1]);
        $this->assertTrue($day->is_time_only());
        $this->assertEquals(60.0, $day->tick);
        $this->assertEquals(15.0, $day->minortick);
        $this->assertSame(0, $day->decimals());
        $this->assertEquals(540.0, $day->normalise(547));
        $this->assertSame('09:00', $day->format_value(540));
        $this->assertSame('09:00', $day->format_input(540));
        $this->assertSame('+1 h 30 min', $day->format_delta(90));
        $this->assertSame('-5 min', $day->format_delta(-5));
        $this->assertSame('0 min', $day->format_delta(0));
        $this->assertFalse($day->is_reachable(545, 0));
        $this->assertTrue($day->is_reachable(545, 5));

        $week = axis::from_options((object)['axistype' => 'datetime', 'axismin' => '2026-03-02', 'axismax' => '2026-03-09',
            'tickinterval' => '1 d', 'minortickinterval' => '6 h', 'snaptoticks' => 0]);
        $this->assertFalse($week->is_time_only());
        $this->assertTrue($week->shows_time());
        $value = axis::parse_value('datetime', '2026-03-04 13:07');
        $this->assertEquals($value, $week->normalise($value + 0.4));
        $this->assertSame('2026-03-04 13:07', $week->format_value($value));
        $this->assertSame('2026-03-04 13:07', $week->format_input($value));
        $this->assertSame('+1 d 2 h', $week->format_delta(1560));

        $daily = axis::from_options((object)['axistype' => 'datetime', 'axismin' => '2026-01-01', 'axismax' => '2026-03-01',
            'tickinterval' => '1 w', 'minortickinterval' => '1 d', 'snaptoticks' => 1]);
        $this->assertFalse($daily->shows_time());
        $this->assertSame('2026-01-15', $daily->format_value(axis::parse_value('datetime', '2026-01-15')));
        // A value off midnight keeps its time in the author field, so it reads back unchanged.
        $this->assertSame('2026-01-15 12:00', $daily->format_input(axis::parse_value('datetime', '2026-01-15 12:00')));

        // Missing intervals give a readable one.
        $plain = axis::from_options((object)['axistype' => 'datetime', 'axismin' => '00:00', 'axismax' => '24:00']);
        $this->assertEquals(180.0, $plain->tick);
        $this->assertSame('24:00', $plain->format_value(1440));
    }

    /**
     * Author inputs read back as the value they show, and fractional steps keep their decimals.
     */
    public function test_format_input_round_trip(): void {
        $quarter = axis::from_options((object)['axistype' => 'numeric', 'axismin' => '0', 'axismax' => '10',
            'tickinterval' => '1', 'minortickinterval' => '0.25', 'snaptoticks' => 1]);
        $this->assertSame(2, $quarter->decimals());
        $this->assertSame('0.25', $quarter->format_input(0.25));
        $this->assertSame('7.75', $quarter->format_value(7.75));
        $whole = axis::from_options((object)['axistype' => 'numeric', 'axismin' => '0', 'axismax' => '100',
            'tickinterval' => '10', 'snaptoticks' => 1]);
        $this->assertSame('42', $whole->format_input(42));
        $this->assertSame('33.333333', $whole->format_input(100 / 3));
        $dates = axis::from_options((object)['axistype' => 'date', 'axismin' => '1700', 'axismax' => '1900',
            'tickinterval' => '20', 'snaptoticks' => 0]);
        foreach ([1789.0, 1789.5, 1776.53] as $value) {
            $text = $dates->format_input($value);
            $this->assertEqualsWithDelta($value, axis::parse_value('date', $text), 1e-6, $text);
        }
    }
}
