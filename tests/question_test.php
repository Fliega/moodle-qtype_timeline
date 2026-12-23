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

namespace qtype_timeline;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_timeline\local\axis;
use qtype_timeline\local\response;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');

#[CoversClass(\qtype_timeline_question::class)]
#[CoversClass(grading\grader::class)]
#[CoversClass(grading\grade_result::class)]
/**
 * Tests for the question definition class.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline_question
 * @covers \qtype_timeline\grading\grader
 * @covers \qtype_timeline\grading\grade_result
 */
final class question_test extends \advanced_testcase {
    /**
     * Answer array from placements and arrows.
     *
     * @param array $placements Card number => [x, lane|y].
     * @param array $edges Arrows [from, to, label].
     * @return array
     */
    private function answer(array $placements, array $edges = []): array {
        $p = [];
        foreach ($placements as $number => $place) {
            $p[$number] = $place;
        }
        return ['answer' => json_encode(['p' => (object)$p, 'e' => $edges])];
    }

    /**
     * The correct response earns full marks in every mode.
     */
    public function test_correct_response_is_right_in_every_mode(): void {
        $this->resetAfterTest();
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $question = \qtype_timeline_test_helper::make($which);
            $correct = $question->get_correct_response();
            $this->assertNotEmpty($correct, $which);
            [$fraction, $state] = $question->grade_response($correct);
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-7, $which);
            $this->assertEquals(\question_state::$gradedright, $state, $which);
            $this->assertTrue($question->is_complete_response($correct));
            $this->assertNotEmpty($question->get_right_answer_summary());
        }
    }

    /**
     * Periods on a date and time axis: right answer, summaries and responses from before periods existed.
     */
    public function test_schedule_periods(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('schedule');
        $this->assertSame([1, 2, 3], $question->get_duration_cards());
        $summary = 'Stand-up: 09:00 to 09:15; Workshop: 10:00 to 12:00; Lunch break: 12:30 to 13:30; Release: 16:00';
        $this->assertSame($summary, $question->get_right_answer_summary());
        // Workshop starts right and ends 45 minutes late; the others are right.
        $response = $this->answer([1 => ['x' => 540, 'x2' => 555], 2 => ['x' => 600, 'x2' => 765],
            3 => ['x' => 750, 'x2' => 810], 4 => ['x' => 960]]);
        [$fraction] = $question->grade_response($response);
        // Workshop: start 1, end 1 - 30 / 30 = 0.
        $this->assertEqualsWithDelta((3 + 0.5) / 4, $fraction, 1e-7);
        $this->assertStringContainsString('Workshop: 10:00 to 12:45', $question->summarise_response($response));
        // An answer without ends is still valid: each period ends where it starts.
        $old = $this->answer([1 => ['x' => 540], 2 => ['x' => 600]]);
        $this->assertTrue($question->is_complete_response($old));
        $this->assertStringContainsString('Stand-up: 09:00 to 09:00', $question->summarise_response($old));
    }

    /**
     * Scale mode: partial credit, distractor penalty and summaries.
     */
    public function test_scale_partial_and_distractor(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->start_attempt(new \question_attempt_step(), 1);
        // 1776 right, 1789 placed at 1794 (4 years outside tolerance 1, falloff 10: 0.6), Vienna missing.
        $response = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1794]]);
        [$fraction] = $question->grade_response($response);
        $this->assertEqualsWithDelta((1 + 0.6 + 0) / 3, $fraction, 1e-6);
        $this->assertSame([1, 3], $question->get_num_parts_right($response));

        $withdistractor = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1789], 3 => ['x' => 1815], 4 => ['x' => 1800]]);
        [$fraction] = $question->grade_response($withdistractor);
        $this->assertEqualsWithDelta(0.75, $fraction, 1e-6);
        $this->assertStringContainsString('Treaty of Lisbon: 1800', $question->summarise_response($withdistractor));

        $cleared = $question->clear_wrong_from_response($response);
        $this->assertSame('{"p":{"1":{"x":1776.0}},"e":[]}', $cleared['answer']);
        $this->assertFalse($question->is_complete_response([]));
        $this->assertNotEmpty($question->get_validation_error([]));
        $this->assertTrue($question->is_same_response($response, ['answer' => '{"p":{"2":{"x":1794},"1":{"x":1776}}}']));
    }

    /**
     * Swimlane mode: right time, wrong lane.
     */
    public function test_swimlane_wrong_lane(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('swimlane');
        $response = $this->answer([
            1 => ['x' => 1989, 'l' => 1], 2 => ['x' => 1991, 'l' => 1], 3 => ['x' => 1969, 'l' => 2], 4 => ['x' => 1969, 'l' => 3],
        ]);
        [$fraction] = $question->grade_response($response);
        $this->assertEqualsWithDelta(0.875, $fraction, 1e-6);
        $this->assertSame([3, 4], $question->get_num_parts_right($response));
        $this->assertStringContainsString('(Politics)', $question->summarise_response($response));
    }

    /**
     * Causal and hybrid modes combine arrows and positions.
     */
    public function test_causal_and_hybrid(): void {
        $this->resetAfterTest();
        $causal = \qtype_timeline_test_helper::make('causal');
        $places = [1 => ['x' => 0.1, 'y' => 0.5], 2 => ['x' => 0.3, 'y' => 0.5], 3 => ['x' => 0.5, 'y' => 0.5],
            4 => ['x' => 0.7, 'y' => 0.5]];
        // Two of three arrows, one with the wrong label: P = 1.5 / 2, R = 1.5 / 3.
        [$fraction] = $causal->grade_response($this->answer($places, [[1, 2, 0], [2, 3, 1]]));
        $this->assertEqualsWithDelta(0.6, $fraction, 1e-6);
        // Shortcut with transitive credit enabled in the sample.
        $result = $causal->grade_response_object($causal->parse_response($this->answer($places, [[1, 3, 0]])));
        $this->assertSame('transitive', $result->topology->edges[0]->status);
        $classified = $causal->classify_response($this->answer($places, [[1, 2, 0], [3, 2, -1], [1, 4, -1]]));
        $this->assertSame('placed', $classified[1]->responseclassid);
        $this->assertSame('distractorok', $classified[5]->responseclassid);
        $this->assertSame(['drawn', 'reversed', 'missing', 'some'], [$classified['arrow1']->responseclassid,
            $classified['arrow2']->responseclassid, $classified['arrow3']->responseclassid,
            $classified['extraarrows']->responseclassid]);

        $hybrid = \qtype_timeline_test_helper::make('hybrid');
        $positions = [1 => ['x' => 1], 2 => ['x' => 10], 3 => ['x' => 18], 4 => ['x' => 25]];
        [$fraction] = $hybrid->grade_response($this->answer($positions));
        // All positions right, no arrows: 60 % axis weight.
        $this->assertEqualsWithDelta(0.6, $fraction, 1e-6);
    }

    /**
     * Attempt state, regrade checks and response parsing.
     */
    public function test_attempt_state_and_regrade(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->shufflecards = true;
        $step = new \question_attempt_step();
        $question->start_attempt($step, 1);
        $order = $question->get_card_order();
        sort($order);
        $this->assertSame([1, 2, 3, 4], $order);

        $other = \qtype_timeline_test_helper::make('scale');
        $other->apply_attempt_state(new \question_attempt_step(['_order' => '3,1,9']));
        $this->assertSame([3, 1, 2, 4], $other->get_card_order());
        $this->assertNull($question->validate_can_regrade_with_other_version($other));
        $this->assertNotNull($question->validate_can_regrade_with_other_version(\qtype_timeline_test_helper::make('causal')));
        $this->assertInstanceOf(response::class, $question->parse_response([]));
    }

    /**
     * Regrading after cards were added, removed and reordered maps old responses by card key.
     */
    public function test_regrade_with_changed_cards(): void {
        $this->resetAfterTest();
        $v1 = \qtype_timeline_test_helper::make_scale_version(['1', '2', '3', '4']);
        // Version 2 drops the Bastille, adds the Louisiana Purchase as card 2 and keeps the rest.
        $v2 = \qtype_timeline_test_helper::make_scale_version(['1', 'knew', '3', '4']);
        $this->assertNull($v2->validate_can_regrade_with_other_version($v1));
        $this->assertNotNull($v2->validate_can_regrade_with_other_version(\qtype_timeline_test_helper::make('causal')));

        $first = new \question_attempt_step(['_order' => '4,2,3,1']);
        $data = $v2->update_attempt_state_data_for_new_version($first, $v1);
        $this->assertSame('4,3,1', $data['_order']);
        $maps = json_decode($data['_cardmap'], true);
        $this->assertSame(['1' => 1, '3' => 3, '4' => 4], $maps['']);
        $this->assertSame($maps[''], $maps[$v1->get_numbering()]);
        $v2->apply_attempt_state(new \question_attempt_step($data));
        $this->assertSame([4, 3, 1, 2], $v2->get_card_order());

        // A response saved with version 1 (Bastille as card 2) loses the Bastille; the new card starts in the bank.
        $old = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1789], 3 => ['x' => 1815]]);
        $parsed = $v2->parse_response($old);
        $this->assertSame([1, 3], array_keys($parsed->get_placements()));
        [$fraction] = $v2->grade_response($old);
        $this->assertEqualsWithDelta(2 / 3, $fraction, 1e-7);
        $this->assertSame($parsed->to_json(), $v2->parse_response($old + ['numbering' => $v1->get_numbering()])->to_json());
        // A response saved after the regrade carries the current numbering and is not mapped again.
        $new = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1803], 3 => ['x' => 1815]]) + ['numbering' => $v2->get_numbering()];
        [$fraction] = $v2->grade_response($new);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        // The second mark, because the first belongs to the places in the bank before the regrade.
        $this->assertSame('p1', $v2->get_correct_response()['numbering']);
        [$fraction] = $v2->grade_response($v2->get_correct_response());
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);

        // Regrading again with version 3 (cards reordered) composes the maps.
        $v3 = \qtype_timeline_test_helper::make_scale_version(['3', '1', '4', 'knew']);
        $data3 = $v3->update_attempt_state_data_for_new_version(new \question_attempt_step($data), $v2);
        $v3->apply_attempt_state(new \question_attempt_step($data3));
        $maps = json_decode($data3['_cardmap'], true);
        $this->assertSame(['1' => 2, '3' => 1, '4' => 3], $maps['']);
        $this->assertSame(['1' => 2, '2' => 4, '3' => 1, '4' => 3], $maps[$v2->get_numbering()]);
        $this->assertSame('3,1,2,4', $data3['_order']);
        $places = json_decode($v3->parse_response($old)->to_json(), true)['p'];
        $this->assertSame([1 => ['x' => 1815.0], 2 => ['x' => 1776.0]], $places);
        [$fraction] = $v3->grade_response($new);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);

        // Nothing moved: no map is stored.
        $same = \qtype_timeline_test_helper::make_scale_version(['1', '2', '3', '4']);
        $data = $same->update_attempt_state_data_for_new_version($first, $v1);
        $this->assertArrayNotHasKey('_cardmap', $data);
        $this->assertSame('4,2,3,1', $data['_order']);
    }

    /**
     * The browser numbers the cards by their place in the bank, and the server translates that back.
     */
    public function test_cards_are_numbered_by_place(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->shufflecards = true;
        $step = new \question_attempt_step();
        $question->start_attempt($step, 1);
        $this->assertSame('1', $step->get_qt_var('_byposition'));

        $question->apply_attempt_state(new \question_attempt_step(['_order' => '3,1,4,2', '_byposition' => '1']));
        $this->assertSame([3 => 1, 1 => 2, 4 => 3, 2 => 4], $question->get_shown_numbers());
        $right = $this->answer([2 => ['x' => 1776], 4 => ['x' => 1789], 1 => ['x' => 1815]]);
        $this->assertSame([1, 2, 3], array_keys($question->parse_response($right)->get_placements()));
        // The mark cannot be left out, forged or replaced to use the numbers of the question.
        foreach ([[], ['numbering' => 'p0'], ['numbering' => 'p7'], ['numbering' => $question->get_numbering()]] as $mark) {
            [$fraction] = $question->grade_response($right + $mark);
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        }
        $asentered = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1789], 3 => ['x' => 1815]]);
        [$fraction] = $question->grade_response($asentered + ['numbering' => $question->get_numbering()]);
        $this->assertLessThan(0.5, $fraction);

        $correct = $question->get_correct_response();
        $this->assertSame('p0', $correct['numbering']);
        $this->assertEqualsCanonicalizing([1, 2, 4], array_keys(json_decode($correct['answer'], true)['p']));
        [$fraction] = $question->grade_response($correct);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        $cleared = $question->clear_wrong_from_response($this->answer([2 => ['x' => 1776], 4 => ['x' => 1899]]));
        $this->assertSame([2], array_keys(json_decode($cleared['answer'], true)['p']));

        // Students see their cards in bank order, reports in the order of the question.
        $response = $question->parse_response($right);
        $this->assertStringStartsWith('Congress of Vienna', $question->summarise_response_object($response, true));
        $this->assertStringStartsWith('Declaration of Independence', $question->summarise_response($right));
    }

    /**
     * Arrows are translated together with their cards.
     */
    public function test_arrows_are_numbered_by_place(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('causal');
        $question->apply_attempt_state(new \question_attempt_step(['_order' => '5,4,3,2,1', '_byposition' => '1']));
        $places = array_fill_keys([2, 3, 4, 5], ['x' => 0.5, 'y' => 0.5]);
        // Every expected arrow, by place: 1 to 2 is 5 to 4, 2 to 3 is 4 to 3, 2 to 4 is 4 to 2.
        [$fraction] = $question->grade_response($this->answer($places, [[5, 4, 0], [4, 3, 0], [4, 2, 1]]));
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        [$fraction] = $question->grade_response($question->get_correct_response());
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
    }

    /**
     * Attempts from before the change keep their responses, and may go on with either numbering.
     */
    public function test_older_attempts_still_grade_the_same(): void {
        $this->resetAfterTest();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->apply_attempt_state(new \question_attempt_step(['_order' => '3,1,4,2']));
        $old = $this->answer([1 => ['x' => 1776], 2 => ['x' => 1789], 3 => ['x' => 1815]]);
        foreach ([[], ['numbering' => $question->get_numbering()]] as $mark) {
            [$fraction] = $question->grade_response($old + $mark);
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        }
        // The same answer saved again from a page shown after the update.
        $new = $this->answer([2 => ['x' => 1776], 4 => ['x' => 1789], 1 => ['x' => 1815]])
            + ['numbering' => $question->get_response_numbering()];
        [$fraction] = $question->grade_response($new);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
        $this->assertTrue($question->is_same_response($old, $new));
    }

    /**
     * Responses by place follow their cards when an attempt is regraded, also more than once.
     */
    public function test_regrade_of_responses_by_place(): void {
        $this->resetAfterTest();
        $v1 = \qtype_timeline_test_helper::make_scale_version(['1', '2', '3', '4']);
        $v2 = \qtype_timeline_test_helper::make_scale_version(['1', 'knew', '3', '4']);
        $v3 = \qtype_timeline_test_helper::make_scale_version(['1', '2', '3', '4']);
        $first = new \question_attempt_step(['_order' => '4,2,3,1', '_byposition' => '1']);
        // Places 4 and 3 are the Declaration (key 1) and Vienna (key 3), place 2 is the Bastille (key 2).
        $response = $this->answer([4 => ['x' => 1776], 2 => ['x' => 1789], 3 => ['x' => 1815]]) + ['numbering' => 'p0'];

        $data = $v2->update_attempt_state_data_for_new_version($first, $v1);
        $this->assertSame('4,3,1', $data['_order']);
        $v2->apply_attempt_state(new \question_attempt_step($data));
        $this->assertSame([1, 3], array_keys($v2->parse_response($response)->get_placements()));
        $this->assertSame('p1', $v2->get_response_numbering());
        // Saved after the regrade, with the bank in the order 4, 3, 1, 2.
        $later = $this->answer([3 => ['x' => 1776], 2 => ['x' => 1815]]) + ['numbering' => 'p1'];
        $this->assertSame([1, 3], array_keys($v2->parse_response($later)->get_placements()));

        // Version 3 has the cards of version 1 again, but the bank keeps the order of the regraded attempt.
        $data = $v3->update_attempt_state_data_for_new_version(new \question_attempt_step($data), $v2);
        $v3->apply_attempt_state(new \question_attempt_step($data));
        $this->assertSame('p2', $v3->get_response_numbering());
        foreach ([$response, $later] as $saved) {
            $places = $v3->parse_response($saved)->get_placements();
            $this->assertSame([1, 3], array_keys($places));
            $this->assertSame([1776.0, 1815.0], array_column($places, 'x'));
        }
        [$fraction] = $v3->grade_response($v3->get_correct_response());
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
    }

    /**
     * Axes, ticks, targets and tolerances for the right answer check.
     *
     * @return array
     */
    public static function grid_provider(): array {
        $axes = [
            'years, minor 10' => ['date', '1700', '1900', '20', '10'],
            'years, minor 1' => ['date', '1700', '1900', '20', '1'],
            'years, tick 7' => ['date', '1700', '1900', '7', ''],
            'months' => ['date', '2000', '2002', '1', '0.25'],
            'numbers, quarter' => ['numeric', '-5', '5', '1', '0.25'],
            'numbers, tick 30' => ['numeric', '0', '100', '30', ''],
            'numbers, minor 3' => ['numeric', '0', '100', '10', '3'],
        ];
        $cases = [];
        foreach ($axes as $name => $axis) {
            foreach ([0, 1] as $snap) {
                $cases[$name . ($snap ? ', snapped' : ', free')] = array_merge($axis, [$snap]);
            }
        }
        return $cases;
    }

    /**
     * The right answer of every question grades to full marks, whatever the snapping.
     *
     * Questions the form accepts are checked as they are, and questions saved before 1.1.0
     * with unreachable targets are graded from the nearest tick, so they pass too.
     *
     * @param string $type Axis type.
     * @param string $min Axis start.
     * @param string $max Axis end.
     * @param string $tick Major tick.
     * @param string $minor Minor tick.
     * @param int $snap Snap to ticks.
     * @dataProvider grid_provider
     */
    #[DataProvider('grid_provider')]
    public function test_right_answer_grades_full_over_grid(
        string $type,
        string $min,
        string $max,
        string $tick,
        string $minor,
        int $snap
    ): void {
        $this->resetAfterTest();
        $data = \qtype_timeline_test_helper::question_data('scale');
        $data->options->axistype = $type;
        $data->options->axismin = $min;
        $data->options->axismax = $max;
        $data->options->tickinterval = $tick;
        $data->options->minortickinterval = $minor;
        $data->options->snaptoticks = $snap;
        $axis = axis::from_options($data->options);
        $span = $axis->max - $axis->min;
        $targets = [$axis->min, $axis->max];
        foreach ([0.13, 0.38, 0.5, 0.76, 0.97] as $share) {
            $targets[] = round($axis->min + $span * $share, 4);
        }
        $nodes = array_values($data->options->nodes);
        foreach ($targets as $target) {
            foreach ([0, 0.5, 1, 2, 5] as $tolerance) {
                foreach ([0, 1, 2] as $row) {
                    $nodes[$row]->targetpos = $target;
                    $nodes[$row]->tolerance = $tolerance * $axis->snap_step() / 2 + $row * $tolerance;
                }
                $question = (new \qtype_timeline())->make_question($data);
                $label = "{$target} ± {$nodes[0]->tolerance}";
                [$fraction] = $question->grade_response($question->get_correct_response());
                $this->assertEqualsWithDelta(1.0, $fraction, 1e-7, $label);
                if (!$snap) {
                    $this->assertTrue($axis->is_reachable($target, (float)$nodes[0]->tolerance), $label);
                }
            }
        }
    }
}
