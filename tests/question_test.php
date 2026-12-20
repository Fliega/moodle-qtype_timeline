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
        foreach (['scale', 'swimlane', 'causal', 'hybrid'] as $which) {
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
        $classified = $causal->classify_response($this->answer($places, [[1, 2, 0]]));
        $this->assertArrayHasKey(0, $classified);
        $this->assertSame('placed', $classified[1]->responseclassid);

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
}
