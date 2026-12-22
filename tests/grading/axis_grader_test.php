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

namespace qtype_timeline\grading;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_timeline\local\axis;
use qtype_timeline\local\card;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\response;

#[CoversClass(axis_grader::class)]
#[CoversClass(axis_result::class)]
#[CoversClass(card_result::class)]
/**
 * Tests for the axis grader.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\grading\axis_grader
 * @covers \qtype_timeline\grading\axis_result
 * @covers \qtype_timeline\grading\card_result
 */
final class axis_grader_test extends \advanced_testcase {
    /**
     * Cases for the tolerance window with linear decay.
     *
     * @return array
     */
    public static function position_provider(): array {
        return [
            'exact' => [1789, 1789, 0, 0, 1.0],
            'inside tolerance' => [1793, 1789, 5, 10, 1.0],
            'edge of tolerance' => [1794, 1789, 5, 10, 1.0],
            'half falloff' => [1799, 1789, 5, 10, 0.5],
            'beyond falloff' => [1810, 1789, 5, 10, 0.0],
            'no falloff' => [1795, 1789, 5, 0, 0.0],
            'below target' => [1779, 1789, 5, 10, 0.5],
        ];
    }

    /**
     * PosScore = clamp(1 - (|x - target| - tol) / falloff, 0, 1).
     *
     * @param float $value Student value.
     * @param float $target Target.
     * @param float $tolerance Tolerance.
     * @param float $falloff Falloff.
     * @param float $expected Expected score.
     * @dataProvider position_provider
     */
    #[DataProvider('position_provider')]
    public function test_position_score(float $value, float $target, float $tolerance, float $falloff, float $expected): void {
        $this->assertEqualsWithDelta($expected, axis_grader::position_score($value, $target, $tolerance, $falloff), 1e-9);
    }

    /**
     * Cards used by the tests: three events and a distractor, two lanes.
     *
     * @return card[]
     */
    private function cards(): array {
        return [
            1 => new card(1, 11, 'A', target: 10, tolerance: 1, lane: 1),
            2 => new card(2, 12, 'B', target: 20, tolerance: 1, lane: 2, weight: 2),
            3 => new card(3, 13, 'C', target: 30, tolerance: 1, lane: 1),
            4 => new card(4, 14, 'D', isdistractor: true),
        ];
    }

    /**
     * Weighted score, lanes and distractors.
     */
    public function test_grade_weights_lanes_distractors(): void {
        $this->resetAfterTest();
        $axis = new axis('numeric', 0, 100, 10, 1, '', false);
        $config = new grading_config(falloff: 10, lanemultiplier: 0.5);
        $grader = new axis_grader($axis, $config, true);
        $response = response::from_parts([
            1 => ['x' => 10, 'lane' => 1],
            2 => ['x' => 26, 'lane' => 1],
            4 => ['x' => 50, 'lane' => 1],
        ]);
        $result = $grader->grade($this->cards(), $response);
        $this->assertSame(card_result::CORRECT, $result->cards[1]->status);
        $this->assertTrue($result->cards[1]->is_fully_correct());
        // B: 5 outside tolerance with falloff 10 gives 0.5, wrong lane halves it.
        $this->assertSame(card_result::NEAR, $result->cards[2]->status);
        $this->assertFalse($result->cards[2]->lanecorrect);
        $this->assertEqualsWithDelta(0.25, $result->cards[2]->score, 1e-9);
        $this->assertEqualsWithDelta(6.0, $result->cards[2]->delta, 1e-9);
        $this->assertSame(card_result::UNPLACED, $result->cards[3]->status);
        $this->assertSame(card_result::DISTRACTOR_PLACED, $result->cards[4]->status);
        $this->assertSame(1, $result->placeddistractors);
        // Weighted: (1 * 1 + 2 * 0.25 + 1 * 0) / 4.
        $this->assertEqualsWithDelta(0.375, $result->score, 1e-9);
    }

    /**
     * Order fallback gives credit for correct relative order.
     */
    public function test_order_fallback(): void {
        $this->resetAfterTest();
        $axis = new axis('numeric', 0, 100, 10, 1, '', false);
        $response = response::from_parts([1 => ['x' => 50], 2 => ['x' => 60], 3 => ['x' => 70]]);
        $without = (new axis_grader($axis, new grading_config(), false))->grade($this->cards(), $response);
        $this->assertEqualsWithDelta(0.0, $without->score, 1e-9);
        $with = (new axis_grader($axis, new grading_config(orderfallback: true, ordercredit: 0.4), false))
            ->grade($this->cards(), $response);
        $this->assertSame(card_result::ORDERED, $with->cards[2]->status);
        $this->assertEqualsWithDelta(0.4, $with->score, 1e-9);

        $swapped = response::from_parts([1 => ['x' => 60], 2 => ['x' => 50], 3 => ['x' => 70]]);
        $result = (new axis_grader($axis, new grading_config(orderfallback: true), false))->grade($this->cards(), $swapped);
        $this->assertSame(card_result::INCORRECT, $result->cards[1]->status);
        $this->assertSame(card_result::INCORRECT, $result->cards[2]->status);
        $this->assertSame(card_result::ORDERED, $result->cards[3]->status);
    }

    /**
     * Periods are scored by both ends, or by overlap.
     */
    public function test_periods(): void {
        $this->resetAfterTest();
        $axis = new axis('datetime', 480, 1080, 60, 15, '', true);
        $cards = [
            1 => new card(1, 11, 'Workshop', target: 600, tolerance: 15, targetend: 720, endtolerance: 15),
            2 => new card(2, 12, 'Release', target: 960),
        ];
        $ends = new axis_grader($axis, new grading_config(falloff: 60), false);
        $overlap = new axis_grader($axis, new grading_config(falloff: 60, intervalscoring: 'overlap'), false);

        // Within both tolerances: full credit either way.
        $right = response::from_parts([1 => ['x' => 615, 'x2' => 705], 2 => ['x' => 960]]);
        foreach ([$ends, $overlap] as $grader) {
            $result = $grader->grade($cards, $right);
            $this->assertSame(card_result::CORRECT, $result->cards[1]->status);
            $this->assertEqualsWithDelta(1.0, $result->score, 1e-9);
            $this->assertEqualsWithDelta(15.0, $result->cards[1]->delta, 1e-9);
            $this->assertEqualsWithDelta(-15.0, $result->cards[1]->enddelta, 1e-9);
            $this->assertNull($result->cards[2]->enddelta);
        }

        // Start right, end 45 minutes late: 30 beyond the tolerance of a falloff of 60.
        $late = response::from_parts([1 => ['x' => 600, 'x2' => 765]]);
        $result = $ends->grade($cards, $late);
        $this->assertSame(card_result::NEAR, $result->cards[1]->status);
        $this->assertEqualsWithDelta((1 + 0.5) / 2, $result->cards[1]->score, 1e-9);
        $this->assertEqualsWithDelta(45.0, $result->cards[1]->enddelta, 1e-9);
        // Overlap: 120 of 165 minutes.
        $this->assertEqualsWithDelta(120 / 165, $overlap->grade($cards, $late)->cards[1]->score, 1e-9);

        // No overlap at all.
        $apart = response::from_parts([1 => ['x' => 840, 'x2' => 900]]);
        $this->assertSame(card_result::INCORRECT, $overlap->grade($cards, $apart)->cards[1]->status);
        $this->assertEqualsWithDelta(0.0, $ends->grade($cards, $apart)->cards[1]->score, 1e-9);

        // A response from before periods existed ends where it starts.
        $point = response::from_parts([1 => ['x' => 600]]);
        $this->assertEqualsWithDelta(0.5 * (1 + 0), $ends->grade($cards, $point)->cards[1]->score, 1e-9);
        $this->assertEqualsWithDelta(0.0, $overlap->grade($cards, $point)->cards[1]->score, 1e-9);
        $this->assertEqualsWithDelta(1.0, axis_grader::overlap_score(5, 5, 5, 5), 1e-9);
    }

    /**
     * A card whose target no snapped position can reach is graded from the nearest tick.
     */
    public function test_unreachable_target_graded_from_tick(): void {
        $this->resetAfterTest();
        $axis = new axis('date', 1700, 1900, 20, 10, '', true);
        $grader = new axis_grader($axis, new grading_config(falloff: 0), false);
        $cards = [1 => new card(1, 11, 'Independence', target: 1776, tolerance: 2)];
        $result = $grader->grade($cards, response::from_parts([1 => ['x' => 1780, 'lane' => 0]]));
        $this->assertSame(card_result::CORRECT, $result->cards[1]->status);
        $this->assertEqualsWithDelta(1.0, $result->score, 1e-9);
        $this->assertEqualsWithDelta(0.0, $result->cards[1]->delta, 1e-9);
        $result = $grader->grade($cards, response::from_parts([1 => ['x' => 1770, 'lane' => 0]]));
        $this->assertEqualsWithDelta(0.0, $result->score, 1e-9);
    }
}
