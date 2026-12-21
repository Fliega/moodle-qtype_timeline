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

namespace qtype_timeline\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

#[CoversClass(check_draft::class)]
#[CoversClass(try_draft::class)]
/**
 * Tests for the web service functions of the visual editor.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\external\check_draft
 * @covers \qtype_timeline\external\try_draft
 */
final class external_test extends \externallib_advanced_testcase {
    /**
     * Calls try_draft and cleans the result as the web service layer would.
     *
     * @param int $contextid Context.
     * @param string $which Sample.
     * @param array $response Answer.
     * @param array $changes Changed form fields.
     * @return array
     */
    private function try(int $contextid, string $which, array $response, array $changes = []): array {
        $result = try_draft::execute($contextid, \qtype_timeline_test_helper::form_json($which, $changes), json_encode($response));
        return external_api::clean_returnvalue(try_draft::execute_returns(), $result);
    }

    /**
     * The try grades the answer with a breakdown and review data, and stores nothing.
     */
    public function test_try(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $questions = $DB->count_records('question');

        $result = $this->try($context->id, 'scale', ['p' => ['1' => ['x' => 1776], '2' => ['x' => 1791], '4' => ['x' => 1850]]]);
        $this->assertTrue($result['ok']);
        $this->assertSame(['correct', 'near', 'unplaced', 'distractorplaced'], array_column($result['cards'], 'status'));
        $this->assertSame(['100%', '90%', '0%', ''], array_column($result['cards'], 'scoretext'));
        $this->assertSame([1, 2, 3, 4], array_column($result['cards'], 'number'));
        $this->assertNotSame('', $result['penaltytext']);
        $this->assertNotSame('', $result['cards'][1]['deltatext']);
        $review = json_decode($result['review'], true);
        $this->assertEquals(1789, $review['cards']['2']['target']);
        $this->assertSame($questions, $DB->count_records('question'));

        // Card numbers in the breakdown are form rows, also when a row is empty.
        $result = $this->try($context->id, 'causal', ['p' => ['1' => ['x' => 0.1, 'y' => 0.1], '2' => ['x' => 0.5, 'y' => 0.5],
            '3' => ['x' => 0.9, 'y' => 0.9]], 'e' => [[1, 2, 0], [2, 3, 1]]], ['nodetitle.7' => 'Late card']);
        $this->assertSame([1, 2, 3, 4, 5, 8], array_column($result['cards'], 'number'));
        $this->assertSame(['correct', 'wronglabel'], array_column($result['edges'], 'status'));
        $this->assertCount(1, $result['missed']);
        $this->assertGreaterThan(0, $result['fraction']);

        $result = $this->try($context->id, 'scale', [], ['axismax' => '1600']);
        $this->assertFalse($result['ok']);
        $this->assertSame(get_string('authorfixaxis', 'qtype_timeline'), $result['message']);
    }

    /**
     * The checks come back as a list of warnings.
     */
    public function test_check(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $json = \qtype_timeline_test_helper::form_json('hybrid', ['edgefrom.0' => 0]);
        $result = check_draft::execute(\context_system::instance()->id, $json);
        $result = external_api::clean_returnvalue(check_draft::execute_returns(), $result);
        $this->assertSame([1], array_column($result['warnings'], 'card'));
    }

    /**
     * Users who cannot add or edit questions in the context are refused.
     */
    public function test_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);

        $this->setUser($teacher);
        $this->assertTrue($this->try($context->id, 'scale', [])['ok']);

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        check_draft::execute($context->id, \qtype_timeline_test_helper::form_json('scale'));
    }
}
