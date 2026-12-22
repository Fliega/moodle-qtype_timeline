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

#[CoversClass(draft::class)]
#[CoversClass(form_records::class)]
/**
 * Tests for questions on the editing form that are not saved yet.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\draft
 * @covers \qtype_timeline\local\form_records
 */
final class draft_test extends \advanced_testcase {
    /**
     * Loads the test helper.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
    }

    /**
     * A draft grades like the saved question: the right answer earns full marks in every mode.
     */
    public function test_draft_grades_like_saved_question(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $draft = draft::from_json(\qtype_timeline_test_helper::form_json($which));
            $this->assertNull($draft->blocking_problem(), $which);
            $question = $draft->question(\context_system::instance());
            $saved = \qtype_timeline_test_helper::make($which);
            $this->assertSame(count($saved->cards), count($question->cards), $which);
            $this->assertEquals($saved->gradingconfig, $question->gradingconfig, $which);
            [$fraction] = $question->grade_response($question->get_correct_response());
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-9, $which);
            // New cards of a draft get new keys, so only the answers are the same, not the numbering.
            $this->assertSame($saved->get_correct_response()['answer'], $question->get_correct_response()['answer'], $which);
        }
    }

    /**
     * Unknown fields, nested keys and other shapes are left out; data that is not an object is refused.
     */
    public function test_from_json_filters(): void {
        $json = json_encode(['timelinemode' => 'causal', 'nodetitle[0]' => 'A', 'nodetitle[1]' => 'B', 'nodetitle[x]' => 'C',
            'sesskey' => 'abc', 'nodefeedback[0][text]' => '<p>Why</p>', 'nodefeedback[0][itemid]' => '5',
            'nodetitle[2][3]' => 'D', 'edgefrom[0]' => '1', 'edgeto[0]' => '2', 'edgeweight[0]' => ['1']]);
        $records = draft::from_json($json)->records;
        $this->assertSame([1, 2], array_keys($records->nodes));
        $this->assertSame('<p>Why</p>', $records->nodes[1]->feedbackfield['text']);
        $this->assertCount(1, $records->edges);
        $this->expectException(\invalid_parameter_exception::class);
        draft::from_json('"text"');
    }

    /**
     * What stops a try.
     */
    public function test_blocking_problems(): void {
        $this->assertSame(
            get_string('authorfixaxis', 'qtype_timeline'),
            draft::from_json(\qtype_timeline_test_helper::form_json('scale', ['axismax' => '1600']))->blocking_problem()
        );
        $this->assertSame(
            get_string('trynotarget', 'qtype_timeline', 'Storming of the Bastille'),
            draft::from_json(\qtype_timeline_test_helper::form_json('scale', ['nodetarget.1' => '']))->blocking_problem()
        );
        $this->assertSame(
            get_string('errornotenoughcards', 'qtype_timeline'),
            draft::from_json(\qtype_timeline_test_helper::form_json('causal', ['nodetitle' => ['One']]))->blocking_problem()
        );
        $this->assertSame(
            get_string('errornoedges', 'qtype_timeline'),
            draft::from_json(\qtype_timeline_test_helper::form_json('causal', ['edgefrom' => []]))->blocking_problem()
        );
    }

    /**
     * The checks name cards by their form row and find each kind of problem.
     */
    public function test_checks(): void {
        $this->assertSame([], draft::from_json(\qtype_timeline_test_helper::form_json('scale'))->checks());
        $this->assertSame([], draft::from_json(\qtype_timeline_test_helper::form_json('causal'))->checks());

        $json = \qtype_timeline_test_helper::form_json('scale', ['nodetitle.0' => '', 'nodetarget.2' => '1790']);
        $warnings = draft::from_json($json)->checks();
        $this->assertSame([2], array_column($warnings, 'card'));
        $this->assertStringContainsString(get_string(
            'cardnumbertitle',
            'qtype_timeline',
            ['number' => 3, 'title' => 'Congress of Vienna']
        ), $warnings[0]['message']);

        // Lanes keep overlapping windows apart.
        $this->assertSame([], draft::from_json(\qtype_timeline_test_helper::form_json('swimlane'))->checks());
        $warnings = draft::from_json(\qtype_timeline_test_helper::form_json('swimlane', ['nodelane.3' => 2]))->checks();
        $this->assertSame([3], array_column($warnings, 'card'));

        $json = \qtype_timeline_test_helper::form_json('hybrid', ['nodetarget.0' => 'soon', 'edgefrom.0' => 0]);
        $warnings = draft::from_json($json)->checks();
        $this->assertSame(get_string('cardnumbertitle', 'qtype_timeline', ['number' => 1, 'title' => 'Index case']) . ': '
            . get_string('checknotarget', 'qtype_timeline'), $warnings[0]['message']);
        $this->assertSame(get_string('cardnumbertitle', 'qtype_timeline', ['number' => 1, 'title' => 'Index case']) . ': '
            . get_string('checknoarrow', 'qtype_timeline'), $warnings[1]['message']);
        $this->assertCount(2, $warnings);

        $warnings = draft::from_json(\qtype_timeline_test_helper::form_json('schedule', ['nodetargetend.2' => '13:20']))->checks();
        $this->assertSame([3], array_column($warnings, 'card'));
        $this->assertSame(
            [['card' => 0, 'message' => get_string('authorfixaxis', 'qtype_timeline')]],
            draft::from_json(\qtype_timeline_test_helper::form_json('schedule', ['tickinterval' => '']))->checks()
        );
    }
}
