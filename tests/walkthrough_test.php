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

namespace qtype_timeline;

use PHPUnit\Framework\Attributes\CoversClass;
use question_hint_with_parts;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');

#[CoversClass(\qtype_timeline_question::class)]
#[CoversClass(\qtype_timeline_renderer::class)]
/**
 * Walks attempts through the question engine and checks states, marks and output.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline_question
 * @covers \qtype_timeline_renderer
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    /**
     * Canvas configuration in the current output.
     *
     * @return array
     */
    private function canvas_config(): array {
        $this->render();
        $this->assertSame(1, preg_match('/data-config="([^"]*)"/', $this->currentoutput, $matches));
        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Deferred feedback in every mode: save, submit, review.
     */
    public function test_deferred_feedback_every_mode(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $question = \qtype_timeline_test_helper::make($which);
            $this->start_attempt_at_question($question, 'deferredfeedback', 10);
            $this->check_current_state(question_state::$todo);
            $config = $this->canvas_config();
            $this->assertFalse($config['readonly']);
            $this->assertArrayNotHasKey('review', $config);
            $this->assertCount(count($question->cards), $config['cards']);
            $this->assertStringContainsString('data-region="answer"', $this->currentoutput);

            $this->process_submission($question->get_correct_response());
            $this->check_current_state(question_state::$complete);
            $this->quba->finish_all_questions();
            $this->check_current_state(question_state::$gradedright);
            $this->check_current_mark(10);

            $config = $this->canvas_config();
            $this->assertTrue($config['readonly']);
            $this->assertStringNotContainsString('data-region="answer"', $this->currentoutput);
            $this->assertStringContainsString('Well done.', $this->currentoutput);
        }
    }

    /**
     * Review data shows the position error, the right place and the missed arrows.
     */
    public function test_review_of_partial_response(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('hybrid');
        $this->start_attempt_at_question($question, 'deferredfeedback', 10);
        $this->process_submission(['answer' => json_encode([
            'p' => ['1' => ['x' => 1], '2' => ['x' => 14], '3' => ['x' => 18]],
            'e' => [[1, 3, 1], [2, 1, 0]],
        ])]);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gradedpartial);
        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $review = $this->canvas_config()['review'];
        $this->assertSame('correct', $review['cards'][1]['status']);
        $this->assertSame('near', $review['cards'][2]['status']);
        $this->assertEquals(10, $review['cards'][2]['target']);
        $this->assertSame('Off by +4 steps', $review['cards'][2]['deltatext']);
        $this->assertSame('unplaced', $review['cards'][4]['status']);
        $this->assertSame('wronglabel', $review['edges']['1>3']['status']);
        $this->assertSame('incorrect', $review['edges']['2>1']['status']);
        $this->assertSame([[2, 3], [3, 4]], array_map(fn($edge) => [$edge['from'], $edge['to']], $review['missed']));
        $this->assertStringContainsString('Off by +4 steps', $this->currentoutput);
        $this->assertStringContainsString('Vaccination starts: Day 25', $this->currentoutput);
        $this->assertStringContainsString('Market closure: Day 10 (± 1 step)', $this->currentoutput);
    }

    /**
     * Nothing about the right answer reaches the browser while the attempt is open or the review is restricted.
     */
    public function test_answers_are_not_leaked(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('scale');
        $this->start_attempt_at_question($question, 'deferredfeedback', 10);
        $this->render();
        foreach (['1776', '1789', '1815', 'Distractor', 'tolerance&quot;', 'target&quot;'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->currentoutput);
        }
        $this->process_submission(['answer' => '{"p":{"1":{"x":1750}},"e":[]}']);
        $this->quba->finish_all_questions();
        $this->displayoptions->hide_all_feedback();
        $this->assertArrayNotHasKey('review', $this->canvas_config());
        $this->assertStringNotContainsString('1776', $this->currentoutput);
    }

    /**
     * How far a card is off needs "Right answer", its status needs "Whether correct"; the author's feedback stays.
     */
    public function test_feedback_follows_the_review_options(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('hybrid');
        $this->start_attempt_at_question($question, 'deferredfeedback', 10);
        $this->process_submission(['answer' => json_encode([
            'p' => ['1' => ['x' => 1], '2' => ['x' => 14], '3' => ['x' => 18]],
            'e' => [[1, 3, 0], [2, 1, 0]],
        ])]);
        $this->quba->finish_all_questions();
        $near = get_string('statusnear', 'qtype_timeline');
        $summary = get_string('edgesummary', 'qtype_timeline', ['found' => 1, 'expected' => 3]);

        $this->displayoptions->feedback = \question_display_options::VISIBLE;
        $this->displayoptions->correctness = \question_display_options::VISIBLE;
        $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
        $this->render();
        $this->assertStringNotContainsString('Off by', $this->currentoutput);
        $this->assertStringContainsString($near, $this->currentoutput);
        $this->assertStringContainsString($summary, $this->currentoutput);
        $this->assertStringContainsString('Check the decade.', $this->currentoutput);

        $this->displayoptions->correctness = \question_display_options::HIDDEN;
        $this->render();
        $this->assertStringNotContainsString('Off by', $this->currentoutput);
        $this->assertStringNotContainsString($near, $this->currentoutput);
        $this->assertStringNotContainsString($summary, $this->currentoutput);
        $this->assertStringNotContainsString(get_string('edgestatusincorrect', 'qtype_timeline'), $this->currentoutput);
        $this->assertStringContainsString('Check the decade.', $this->currentoutput);
        $this->assertStringContainsString('This is the first link of the chain.', $this->currentoutput);

        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $this->render();
        $this->assertStringContainsString('<span class="ms-1">Off by +4 steps</span>', $this->currentoutput);
    }

    /**
     * The page numbers the cards by their place in the bank, during the attempt and in the review.
     */
    public function test_page_does_not_show_the_order_of_the_author(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->shufflecards = true;
        $this->start_attempt_at_question($question, 'deferredfeedback', 10);
        $order = explode(',', (string)$this->quba->get_question_attempt($this->slot)->get_step(0)->get_qt_var('_order'));
        $titles = array_map(fn(string $number): string => $question->cards[(int)$number]->title, $order);

        $config = $this->canvas_config();
        $this->assertSame([1, 2, 3, 4], array_column($config['cards'], 'number'));
        $this->assertSame($titles, array_column($config['cards'], 'title'));

        $this->process_submission($question->get_correct_response());
        $this->quba->finish_all_questions();
        $this->check_current_mark(10);
        $config = $this->canvas_config();
        $place = array_search('Congress of Vienna', $titles, true) + 1;
        $this->assertEquals(1815, $config['response']['p'][$place]['x']);
        $this->assertEquals(1815, $config['review']['cards'][$place]['target']);
    }

    /**
     * Interactive with multiple tries clears the wrong cards when the hint says so.
     */
    public function test_interactive_clears_wrong_cards(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->hints = [new question_hint_with_parts(1, 'Try the middle again.', FORMAT_HTML, true, true)];
        $this->start_attempt_at_question($question, 'interactive', 3);
        $wrong = '{"p":{"1":{"x":1776},"2":{"x":1850}},"e":[]}';
        $this->process_submission(['answer' => $wrong, '-submit' => 1]);
        $this->check_current_state(question_state::$todo);
        $this->render();
        $this->assertStringContainsString('Try the middle again.', $this->currentoutput);

        $cleared = $question->clear_wrong_from_response(['answer' => $wrong]);
        $this->process_submission($cleared + ['-tryagain' => 1]);
        $this->assertSame([1], array_keys($this->canvas_config()['response']['p']));

        $this->process_submission($question->get_correct_response() + ['-submit' => 1]);
        $this->check_current_state(question_state::$gradedright);
        $this->check_current_mark(2);
    }

    /**
     * "Try again" sends the right cards back as readable JSON, and an empty answer when every card is wrong.
     */
    public function test_try_again_fields_of_cleared_answer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $answers = [
            '{"p":{"1":{"x":1776},"2":{"x":1850}},"e":[]}' => ['p' => [1 => ['x' => 1776]], 'e' => []],
            '{"p":{"1":{"x":1850},"2":{"x":1710}},"e":[]}' => null,
        ];
        foreach ($answers as $answer => $expected) {
            $question = \qtype_timeline_test_helper::make('scale');
            $question->hints = [new question_hint_with_parts(1, 'Try again.', FORMAT_HTML, true, true)];
            $this->start_attempt_at_question($question, 'interactive', 3);
            $this->process_submission(['answer' => $answer, '-submit' => 1]);
            $this->render();
            $name = preg_quote($this->quba->get_field_prefix($this->slot) . 'answer', '/');
            $this->assertSame(1, preg_match("/<input[^>]*name=\"$name\"[^>]*value=\"([^\"]*)\"/", $this->currentoutput, $matches));
            $value = htmlspecialchars_decode($matches[1], ENT_QUOTES);
            $this->assertEquals($expected, json_decode($value, true));
            $this->assertSame($expected === null, $value === '');
        }
    }

    /**
     * Submitting an empty canvas for checking asks for at least one card.
     */
    public function test_empty_submission_is_invalid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->start_attempt_at_question(\qtype_timeline_test_helper::make('scale'), 'immediatefeedback', 1);
        $this->process_submission(['answer' => '', '-submit' => 1]);
        $this->check_current_state(question_state::$invalid);
        $this->render();
        $this->assertStringContainsString(get_string('pleaseplacecards', 'qtype_timeline'), $this->currentoutput);
    }

    /**
     * A finished attempt is regraded with a version whose cards changed: the mark follows the cards by key.
     */
    public function test_regrade_with_new_version(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $v1 = \qtype_timeline_test_helper::make_scale_version(['1', '2', '3', '4']);
        $this->start_attempt_at_question($v1, 'deferredfeedback', 3);
        $this->render();
        $this->assertStringContainsString('value="p0"', $this->currentoutput);
        $this->process_submission(['answer' => '{"p":{"1":{"x":1776},"2":{"x":1789},"3":{"x":1815}},"e":[]}']);
        $this->quba->finish_all_questions();
        $this->check_current_mark(3);

        $v2 = \qtype_timeline_test_helper::make_scale_version(['3', 'knew', '1', '4']);
        $this->quba->regrade_question($this->slot, true, null, $v2);
        // Declaration and Vienna are still right, the new card was never placed.
        $this->check_current_mark(2);
        $this->check_current_state(question_state::$gradedpartial);
        $this->render();
        $this->assertStringContainsString('Declaration of Independence: 1776', $this->currentoutput);
    }

    /**
     * Teachers are told when a question asks for a scoring method the site does not have.
     */
    public function test_unknown_scoring_notice(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $question = \qtype_timeline_test_helper::make('scale');
        $question->gradingconfig = \qtype_timeline\local\grading_config::from_array(['axisscoring' => 'future']
            + $question->gradingconfig->to_array());
        $question->createdby = get_admin()->id;
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);
        $this->render();
        $this->assertStringContainsString(get_string('unknownscoring', 'qtype_timeline', 'future'), $this->currentoutput);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->render();
        $this->assertStringNotContainsString(get_string('unknownscoring', 'qtype_timeline', 'future'), $this->currentoutput);
    }

    /**
     * The upgrade repairs answers that "Try again" had saved with escaped quotation marks.
     */
    public function test_upgrade_repairs_escaped_answers(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/question/type/timeline/db/upgrade.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $answer = '{"p":{"1":{"x":1776}},"e":[]}';
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('timeline', 'scale', ['category' => $category->id]);
        $this->start_attempt_at_question(\question_bank::load_question($question->id), 'immediatefeedback', 1);
        $this->process_submission(['answer' => s($answer), '-submit' => 1]);
        $this->save_quba();

        set_config('version', 2026122401, 'qtype_timeline');
        $this->assertTrue(xmldb_qtype_timeline_upgrade(2026122401));
        $this->load_quba();
        $this->assertSame($answer, $this->get_question_attempt()->get_last_qt_var('answer'));
    }
}
