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
use qtype_timeline\local\grading_config;

#[CoversClass(scoring::class)]
#[CoversClass(axis_strategy::class)]
#[CoversClass(axis_allornothing::class)]
#[CoversClass(axis_rank::class)]
#[CoversClass(graph_exact::class)]
#[CoversClass(response_classes::class)]
/**
 * Tests for the scoring strategies and their registry.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\grading\scoring
 * @covers \qtype_timeline\grading\axis_strategy
 * @covers \qtype_timeline\grading\axis_allornothing
 * @covers \qtype_timeline\grading\axis_rank
 * @covers \qtype_timeline\grading\graph_exact
 * @covers \qtype_timeline\grading\response_classes
 */
final class scoring_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
    }

    /**
     * A sample question graded with other strategies.
     *
     * @param string $which Sample name.
     * @param array $rules Rules to change.
     * @return \qtype_timeline_question
     */
    private function question(string $which, array $rules): \qtype_timeline_question {
        $question = \qtype_timeline_test_helper::make($which);
        $question->gradingconfig = grading_config::from_array($rules + $question->gradingconfig->to_array());
        return $question;
    }

    /**
     * Grades placements and arrows.
     *
     * @param \qtype_timeline_question $question Question.
     * @param array $places Card number => placement.
     * @param array $edges Arrows [from, to, label].
     * @return grade_result
     */
    private function grade(\qtype_timeline_question $question, array $places, array $edges = []): grade_result {
        $answer = ['answer' => json_encode(['p' => (object)$places, 'e' => $edges])];
        return $question->grade_response_object($question->parse_response($answer));
    }

    /**
     * Names are kept as stored, unknown ones are graded with the default strategy.
     */
    public function test_registry(): void {
        $this->resetAfterTest();
        $this->assertSame(['standard', 'allornothing', 'rank'], scoring::axis_names());
        $this->assertSame(['standard', 'exact'], scoring::graph_names());
        $default = grading_config::from_json('');
        $this->assertSame(['standard', 'standard'], [$default->axisscoring, $default->graphscoring]);
        $config = grading_config::from_array(['axisscoring' => 'Fancy-Thing', 'graphscoring' => '']);
        $this->assertSame('fancything', $config->axisscoring);
        $this->assertSame('standard', $config->graphscoring);
        $this->assertSame('fancything', grading_config::from_json($config->to_json())->axisscoring);
        $this->assertSame(['fancything'], scoring::unknown($config, 'scale'));
        $this->assertSame([], scoring::unknown($config, 'causal'));
        $axis = \qtype_timeline_test_helper::make('scale')->axis;
        $this->assertInstanceOf(axis_grader::class, scoring::axis('fancything', $axis, $config, false));

        $places = ['1' => ['x' => 1776], '2' => ['x' => 1795]];
        $unknown = $this->question('scale', ['axisscoring' => 'fancything']);
        $standard = $this->question('scale', []);
        $this->assertSame(['fancything'], $unknown->get_unknown_scoring());
        $this->assertSame($this->grade($standard, $places)->fraction, $this->grade($unknown, $places)->fraction);
    }

    /**
     * All or nothing: no falloff and no credit in the wrong lane.
     */
    public function test_all_or_nothing(): void {
        $this->resetAfterTest();
        $question = $this->question('scale', ['axisscoring' => 'allornothing']);
        // Card 1 within tolerance, card 2 five years off (standard would give half credit), card 3 not placed.
        $result = $this->grade($question, ['1' => ['x' => 1777], '2' => ['x' => 1795]]);
        $this->assertEqualsWithDelta(1 / 3, $result->fraction, 1e-7);
        $statuses = array_map(fn(card_result $card) => $card->status, $result->axis->cards);
        $this->assertSame([card_result::CORRECT, card_result::INCORRECT, card_result::UNPLACED], array_slice($statuses, 0, 3));
        $right = $this->grade($question, ['1' => ['x' => 1776], '2' => ['x' => 1789], '3' => ['x' => 1815]]);
        $this->assertSame(1.0, $right->fraction);

        $lanes = $this->question('swimlane', ['axisscoring' => 'allornothing']);
        $result = $this->grade($lanes, ['1' => ['x' => 1989, 'l' => 2], '2' => ['x' => 1991, 'l' => 2],
            '3' => ['x' => 1969, 'l' => 2], '4' => ['x' => 1969, 'l' => 3]]);
        $this->assertSame(0.0, $result->axis->cards[1]->score);
        $this->assertFalse($result->axis->cards[1]->lanecorrect);
        $this->assertEqualsWithDelta(0.75, $result->fraction, 1e-7);
        $classes = $lanes->classify_response(['answer' => json_encode(['p' => ['1' => ['x' => 1989, 'l' => 2]]])]);
        $this->assertSame('wronglane', $classes[1]->responseclassid);

        $periods = $this->question('schedule', ['axisscoring' => 'allornothing']);
        $right = $periods->get_correct_response_object()->get_placements();
        $right[2]['x2'] += 60;
        $places = [];
        foreach ($right as $number => $place) {
            $places[(string)$number] = ['x' => $place['x'], 'x2' => $place['x2']];
        }
        $this->assertSame(0.0, $this->grade($periods, $places)->axis->cards[2]->score);
    }

    /**
     * Order only: the share of pairs in the right order.
     */
    public function test_rank(): void {
        $this->resetAfterTest();
        $question = $this->question('scale', ['axisscoring' => 'rank']);
        // Targets 1776 < 1789 < 1815. Card 2 and 3 are swapped, distances do not count.
        $result = $this->grade($question, ['1' => ['x' => 1700], '2' => ['x' => 1900], '3' => ['x' => 1800]]);
        $this->assertEqualsWithDelta(2 / 3, $result->fraction, 1e-7);
        $this->assertSame([1.0, 0.5, 0.5], [$result->axis->cards[1]->score, $result->axis->cards[2]->score,
            $result->axis->cards[3]->score]);
        $this->assertSame(card_result::NEAR, $result->axis->cards[2]->status);
        // An unplaced card breaks all its pairs.
        $result = $this->grade($question, ['1' => ['x' => 1700], '2' => ['x' => 1701]]);
        $this->assertEqualsWithDelta((0.5 + 0.5 + 0) / 3, $result->fraction, 1e-7);
        $ordered = $this->grade($question, ['1' => ['x' => 1701], '2' => ['x' => 1702], '3' => ['x' => 1703]]);
        $this->assertSame(1.0, $ordered->fraction);
        // Right place by target but out of order with its neighbours.
        $classes = $question->classify_response(['answer' => json_encode(['p' => ['1' => ['x' => 1776],
            '2' => ['x' => 1789], '3' => ['x' => 1780]]])]);
        $this->assertSame('misplaced', $classes[2]->responseclassid);
        $this->assertSame('early', $classes[3]->responseclassid);
    }

    /**
     * Exact graph match: everything right or nothing.
     */
    public function test_exact_graph(): void {
        $this->resetAfterTest();
        $question = $this->question('causal', ['graphscoring' => 'exact']);
        $places = [];
        foreach ([1, 2, 3, 4] as $number) {
            $places[(string)$number] = ['x' => $number / 5, 'y' => 0.5];
        }
        $right = [[1, 2, 0], [2, 3, 0], [2, 4, 1]];
        $this->assertSame(1.0, $this->grade($question, $places, $right)->fraction);
        $result = $this->grade($question, $places, array_merge($right, [[1, 3, 0]]));
        $this->assertSame(0.0, $result->fraction);
        $this->assertEqualsWithDelta(0.75, $result->topology->precision, 1e-7);
        $result = $this->grade($question, $places, [[1, 2, 0], [2, 3, 1], [2, 4, 1]]);
        $this->assertSame(0.0, $result->fraction);
        $this->assertSame(edge_result::WRONG_LABEL, $result->topology->edges[1]->status);
        $result = $this->grade($question, $places, [[1, 2, 0]]);
        $this->assertCount(2, $result->topology->missed);
        $this->assertEqualsWithDelta(1 / 3, $result->topology->recall, 1e-7);
    }
}
