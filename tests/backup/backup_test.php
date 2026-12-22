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

namespace qtype_timeline\backup;

use backup;
use backup_controller;
use context_course;
use context_module;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_timeline\local\numbering;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
require_once($CFG->dirroot . '/question/type/timeline/backup/moodle2/backup_qtype_timeline_plugin.class.php');
require_once($CFG->dirroot . '/question/type/timeline/backup/moodle2/restore_qtype_timeline_plugin.class.php');

#[CoversClass(\backup_qtype_timeline_plugin::class)]
#[CoversClass(\restore_qtype_timeline_plugin::class)]
#[CoversClass(numbering::class)]
/**
 * Tests for backup, restore and duplication of timeline questions.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \backup_qtype_timeline_plugin
 * @covers \restore_qtype_timeline_plugin
 * @covers \qtype_timeline\local\numbering
 */
final class backup_test extends \advanced_testcase {
    /**
     * Comparable content of a question: everything except database ids.
     *
     * @param int $questionid Question id.
     * @return array
     */
    private function content(int $questionid): array {
        $options = \question_bank::load_question_data($questionid)->options;
        $strip = function (\stdClass $row): array {
            $row = (array)$row;
            unset($row['id'], $row['questionid'], $row['laneid'], $row['fromnodeid'], $row['tonodeid']);
            return $row;
        };
        $content = [];
        foreach (['lanes', 'nodes', 'edges'] as $group) {
            $content[$group] = array_map($strip, array_values($options->$group));
            unset($options->$group);
        }
        $content['options'] = $strip($options);
        return $content;
    }

    /**
     * Creates a quiz whose own question bank holds one question of each sample.
     *
     * @param \stdClass $course Course.
     * @return array Quiz, module context and question ids by sample name.
     */
    private function create_quiz(\stdClass $course): array {
        $quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $course->id,
            'sumgrades' => count(\qtype_timeline_test_helper::SAMPLES),
        ]);
        $context = context_module::instance($quiz->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $ids = [];
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $ids[$which] = (int)$generator->create_question('timeline', $which, ['category' => $category->id])->id;
            quiz_add_quiz_question($ids[$which], $quiz);
        }
        return [$quiz, $context, $ids];
    }

    /**
     * Duplicates an activity.
     *
     * @param \stdClass $course Course.
     * @param int $cmid Course module id.
     * @return int Course module id of the copy.
     */
    private function duplicate(\stdClass $course, int $cmid): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'duplicate')) {
            return (int)$actions->duplicate($cmid)->id;
        }
        // Moodle 5.1 and earlier.
        return (int)duplicate_module($course, get_fast_modinfo($course)->get_cm($cmid))->id;
    }

    /**
     * Question ids of a module context by question name.
     *
     * @param \context $context Context of the question bank.
     * @return int[]
     */
    private function ids_by_name(\context $context): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT q.name, q.id
               FROM {question} q
               JOIN {question_versions} qv ON qv.questionid = q.id
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qc.contextid = ? AND q.qtype = 'timeline'",
            [$context->id]
        ));
    }

    /**
     * Duplicating a quiz copies every part of its questions, including card files.
     */
    public function test_duplicate_quiz(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        [$quiz, $context, $ids] = $this->create_quiz($course);

        $nodes = array_values($DB->get_records('qtype_timeline_nodes', ['questionid' => $ids['swimlane']], 'sortorder'));
        $DB->set_field('qtype_timeline_nodes', 'content', '<img src="@@PLUGINFILE@@/wall.txt" alt="">', ['id' => $nodes[0]->id]);
        foreach (['nodecontent', 'nodefeedback'] as $area) {
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'qtype_timeline', 'filearea' => $area,
                'itemid' => $nodes[0]->id, 'filepath' => '/', 'filename' => 'wall.txt',
            ], $area);
        }
        \question_bank::notify_question_edited($ids['swimlane']);

        $newcontext = context_module::instance($this->duplicate($course, (int)$quiz->cmid));
        $newids = $this->ids_by_name($newcontext);
        $this->assertCount(count(\qtype_timeline_test_helper::SAMPLES), $newids);
        foreach ($ids as $which => $id) {
            $newid = $newids[\qtype_timeline_test_helper::spec($which)['name']];
            $this->assertNotSame($id, $newid);
            $this->assertEquals($this->content($id), $this->content($newid), $which);
            $question = \question_bank::load_question($newid);
            [$fraction] = $question->grade_response($question->get_correct_response());
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-7, $which);
        }

        // References point at the copied rows, not at the originals.
        $newid = $newids[\qtype_timeline_test_helper::spec('swimlane')['name']];
        $newnodes = array_values($DB->get_records('qtype_timeline_nodes', ['questionid' => $newid], 'sortorder'));
        $this->assertSame(array_column($nodes, 'cardkey'), array_column($newnodes, 'cardkey'));
        $this->assertTrue($DB->record_exists('qtype_timeline_lanes', ['id' => $newnodes[0]->laneid, 'questionid' => $newid]));
        foreach (['nodecontent', 'nodefeedback'] as $area) {
            $file = get_file_storage()->get_file(
                $newcontext->id,
                'qtype_timeline',
                $area,
                $newnodes[0]->id,
                '/',
                'wall.txt'
            );
            $this->assertNotFalse($file);
            $this->assertSame($area, $file->get_content());
        }
    }

    /**
     * Attempts survive a course backup and restore with user data unchanged.
     */
    public function test_restore_with_attempt(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course);
        [$quiz, , $ids] = $this->create_quiz($course);

        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour('deferredfeedback');
        $now = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        foreach ($quba->get_slots() as $slot) {
            $quba->process_action($slot, $quba->get_question($slot)->get_correct_response());
        }
        $quba->finish_all_questions($now);
        \question_engine::save_questions_usage_by_activity($quba);

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = restore_dbops::create_new_course('Restored', 'restored', $course->category);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newquiz = $DB->get_record('quiz', ['course' => $newcourseid], '*', MUST_EXIST);
        $newattempt = $DB->get_record('quiz_attempts', ['quiz' => $newquiz->id], '*', MUST_EXIST);
        $restored = \question_engine::load_questions_usage_by_activity($newattempt->uniqueid);
        foreach ($quba->get_slots() as $slot) {
            $this->assertNotContains((int)$restored->get_question($slot)->id, $ids);
            $this->assertSame($quba->get_response_summary($slot), $restored->get_response_summary($slot));
            $this->assertSame(
                $quba->get_question_attempt($slot)->get_last_qt_var('answer'),
                $restored->get_question_attempt($slot)->get_last_qt_var('answer')
            );
        }
        $restored->regrade_all_questions();
        $this->assertEqualsWithDelta(count(\qtype_timeline_test_helper::SAMPLES), (float)$restored->get_total_mark(), 1e-6);
        $this->assertNotEmpty(context_course::instance($newcourseid));
    }

    /**
     * Questions of a shared bank are matched by content on restore, and copied once they differ.
     */
    public function test_shared_bank_questions_are_reused(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $question = $generator->create_question('timeline', $which, ['category' => $category->id]);
            quiz_add_quiz_question($question->id, $quiz);
        }

        $this->duplicate($course, (int)$quiz->cmid);
        $count = count(\qtype_timeline_test_helper::SAMPLES);
        $this->assertSame($count, $DB->count_records('question', ['qtype' => 'timeline']));
        $this->assertSame($count, $DB->count_records('qtype_timeline_options'));
        $this->assertSame(3, $DB->count_records('qtype_timeline_lanes'));
    }

    /**
     * Broken references get number 0.
     */
    public function test_numbering(): void {
        $options = (object)[
            'lanes' => [(object)['id' => 7]],
            'nodes' => [(object)['id' => 21, 'laneid' => 7], (object)['id' => 22, 'laneid' => null]],
            'edges' => [(object)['fromnodeid' => 22, 'tonodeid' => 99]],
        ];
        numbering::apply($options);
        $this->assertSame([1, 0], array_column($options->nodes, 'lanenumber'));
        $this->assertSame([2, 0], [$options->edges[0]->fromnumber, $options->edges[0]->tonumber]);
    }

    /**
     * Backups made before orientation and card ends existed restore as horizontal, with cards that mark points.
     */
    public function test_convert_backup_without_orientation(): void {
        $data = \restore_qtype_timeline_plugin::convert_backup_to_questiondata([
            'qtype' => 'timeline',
            'name' => 'Old',
            'plugin_qtype_timeline_question' => [
                'timeline' => [['timelinemode' => 'scale', 'axistype' => 'date']],
                'nodes' => ['node' => [['id' => 5, 'laneid' => null]]],
            ],
        ]);
        $this->assertSame('horizontal', $data->options->orientation);
        $this->assertCount(1, $data->options->nodes);
        $this->assertNull($data->options->nodes[0]->targetend);
        $this->assertSame('0.000000', $data->options->nodes[0]->endtolerance);
        $this->assertSame('0', $data->options->nodes[0]->cardkey);
        $this->assertSame([], $data->options->edges);
    }
}
