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
use qtype_timeline\local\schema_reconciler;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');

#[CoversClass(\qtype_timeline::class)]
#[CoversClass(schema_reconciler::class)]
#[CoversClass(privacy\provider::class)]
/**
 * Tests for saving, loading and deleting timeline questions and for the schema.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline
 * @covers \qtype_timeline\local\schema_reconciler
 * @covers \qtype_timeline\privacy\provider
 */
final class questiontype_test extends \advanced_testcase {
    /**
     * Creates a question with the generator.
     *
     * @param string $which Sample.
     * @return \stdClass Saved question row.
     */
    private function create(string $which): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('timeline', $which, ['category' => $category->id]);
    }

    /**
     * Saving and loading keeps every part of each sample.
     */
    public function test_save_and_load(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['scale', 'swimlane', 'causal', 'hybrid'] as $which) {
            $saved = $this->create($which);
            $data = \question_bank::load_question_data($saved->id);
            $spec = \qtype_timeline_test_helper::spec($which);
            $this->assertSame($spec['options']['timelinemode'], $data->options->timelinemode);
            $this->assertCount(count($spec['cards']), $data->options->nodes);
            $this->assertCount(count($spec['edges']), $data->options->edges);
            $this->assertCount(in_array($which, ['swimlane'], true) ? 3 : 0, $data->options->lanes);
            $this->assertCount(2, $data->hints);

            $question = \question_bank::load_question($saved->id);
            $this->assertInstanceOf(\qtype_timeline_question::class, $question);
            [$fraction] = $question->grade_response($question->get_correct_response());
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-7, $which);
        }
        $swimlane = \question_bank::load_question($this->create('swimlane')->id);
        $this->assertSame(2, $swimlane->cards[2]->lane);
        $this->assertSame('#4f6d7a', $swimlane->lanes[1]->colorhex);
        $hybrid = $DB->get_record('qtype_timeline_options', ['questionid' => $this->create('hybrid')->id]);
        $this->assertEqualsWithDelta(0.6, (float)$hybrid->axisweight, 1e-6);
        $this->assertSame(['Direct cause', 'Contributing factor'], json_decode($hybrid->relationtypes));
    }

    /**
     * Editing reuses rows, drops removed cards and keeps arrows consistent.
     */
    public function test_update_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('causal');
        $qtype = new \qtype_timeline();
        $form = \qtype_timeline_test_helper::form_data('causal');
        $form->id = $saved->id;
        $contextid = (int)$DB->get_field('question_categories', 'contextid', ['id' => $saved->category]);
        $form->context = \context::instance_by_id($contextid);
        $form->nodetitle[4] = '';
        $form->edgefrom[] = 1;
        $form->edgeto[] = 1;
        $saved->context = $form->context;
        foreach ((array)$form as $key => $value) {
            $saved->$key = $value;
        }
        $qtype->save_question_options($saved);
        $this->assertSame(4, $DB->count_records('qtype_timeline_nodes', ['questionid' => $saved->id]));
        $this->assertSame(3, $DB->count_records('qtype_timeline_edges', ['questionid' => $saved->id]));

        $qtype->delete_question($saved->id, $form->context->id);
        foreach (['options', 'lanes', 'nodes', 'edges'] as $table) {
            $this->assertSame(0, $DB->count_records('qtype_timeline_' . $table, ['questionid' => $saved->id]));
        }
    }

    /**
     * Exports questions as Moodle XML.
     *
     * @param int[] $ids Question ids.
     * @return string
     */
    private function export(array $ids): string {
        $format = new \qformat_xml();
        $xml = '';
        foreach ($ids as $id) {
            $data = \question_bank::load_question_data($id);
            $data->contextid = \context::instance_by_id($data->contextid)->id;
            $xml .= $format->writequestion($data);
        }
        return '<?xml version="1.0" encoding="UTF-8"?><quiz>' . $xml . '</quiz>';
    }

    /**
     * XML export and import keeps every sample, including files, weights and special characters.
     */
    public function test_xml_round_trip(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['scale', 'swimlane', 'causal', 'hybrid'] as $which) {
            $saved = $this->create($which);
            $nodes = array_values($DB->get_records('qtype_timeline_nodes', ['questionid' => $saved->id], 'sortorder'));
            $DB->update_record('qtype_timeline_nodes', (object)[
                'id' => $nodes[0]->id, 'title' => 'Start <1> & "more" äöü', 'weight' => 2.5,
                'content' => '<p>See <img src="@@PLUGINFILE@@/map.txt" alt=""> &amp; $$x^2$$</p>',
            ]);
            $contextid = (int)$DB->get_field('question_categories', 'contextid', ['id' => $saved->category]);
            get_file_storage()->create_file_from_string([
                'contextid' => $contextid, 'component' => 'qtype_timeline', 'filearea' => 'nodecontent',
                'itemid' => $nodes[0]->id, 'filepath' => '/', 'filename' => 'map.txt',
            ], 'map data');
            \question_bank::notify_question_edited($saved->id);
            $xml = $this->export([(int)$saved->id]);

            $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
            $format = new \qformat_xml();
            $file = make_request_directory() . '/questions.xml';
            file_put_contents($file, $xml);
            $format->setCategory($category);
            $format->setContexts([\context::instance_by_id($category->contextid)]);
            $format->setCourse(get_site());
            $format->setFilename($file);
            $format->setMatchgrades('error');
            $format->setCatfromfile(false);
            $format->setContextfromfile(false);
            $format->setStoponerror(true);
            ob_start();
            $this->assertTrue($format->importpreprocess());
            $this->assertTrue($format->importprocess());
            $this->assertTrue($format->importpostprocess());
            ob_end_clean();
            $newid = (int)reset($format->questionids);
            $this->assertNotSame((int)$saved->id, $newid);

            // The second export equals the first apart from the question number comment.
            $strip = fn(string $text): string => preg_replace('/<!--.*?-->/s', '', $text);
            $this->assertSame($strip($xml), $strip($this->export([$newid])), $which);
            $this->assertStringContainsString('map.txt', $xml);
            $newnode = $DB->get_field('qtype_timeline_nodes', 'id', ['questionid' => $newid, 'sortorder' => 1]);
            $newfile = get_file_storage()->get_file(
                (int)$category->contextid,
                'qtype_timeline',
                'nodecontent',
                (int)$newnode,
                '/',
                'map.txt'
            );
            $this->assertSame('map data', $newfile->get_content());
        }
    }

    /**
     * Statistics parts match classify_response().
     */
    public function test_possible_responses(): void {
        $this->resetAfterTest();
        $qtype = new \qtype_timeline();
        $responses = $qtype->get_possible_responses(\qtype_timeline_test_helper::question_data('causal'));
        $this->assertSame([1, 2, 3, 4, 5, 0], array_keys($responses));
        $this->assertArrayHasKey('distractorok', $responses[5]);
        $this->assertSame(0, $qtype->get_random_guess_score(null));
        $this->assertSame(['Activates (+)', 'Inhibits'], \qtype_timeline::clean_labels("Activates (+)\n\nInhibits\nInhibits"));
    }

    /**
     * Installed tables match install.xml.
     */
    public function test_installed_schema_matches_install_xml(): void {
        global $DB, $CFG;
        $file = new \xmldb_file($CFG->dirroot . '/question/type/timeline/db/install.xml');
        $file->loadXMLStructure();
        foreach ($file->getStructure()->getTables() as $table) {
            $expected = array_map(fn($field) => $field->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($table->getName(), false));
            sort($expected);
            sort($actual);
            $this->assertSame($expected, $actual, $table->getName());
        }
    }

    /**
     * Tables of an earlier build with another schema are renamed and recreated.
     */
    public function test_schema_reconciler(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $this->assertSame([], schema_reconciler::reconcile());

        $table = new \xmldb_table('qtype_timeline_lanes');
        $dbman->drop_table($table);
        $legacy = new \xmldb_table('qtype_timeline_lanes');
        $legacy->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $legacy->add_field('name', XMLDB_TYPE_CHAR, '100', null, null);
        $legacy->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($legacy);
        $DB->insert_record('qtype_timeline_lanes', (object)['name' => 'Old lane']);
        $dbman->drop_table(new \xmldb_table('qtype_timeline_edges'));

        $renamed = schema_reconciler::reconcile();
        $this->assertSame(['qtype_timeline_old_lanes'], $renamed);
        $this->assertTrue($dbman->table_exists('qtype_timeline_edges'));
        $this->assertSame(['qtype_timeline_old_lanes'], schema_reconciler::legacy_tables());
        $this->assertSame(1, $DB->count_records('qtype_timeline_old_lanes'));
        $this->assertArrayHasKey('sortorder', $DB->get_columns('qtype_timeline_lanes', false));
        $dbman->drop_table(new \xmldb_table('qtype_timeline_old_lanes'));
    }

    /**
     * Questions whose options are missing load with a notice flag instead of failing.
     */
    public function test_missing_options_are_flagged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('scale');
        $DB->delete_records('qtype_timeline_options', ['questionid' => $saved->id]);
        \question_bank::notify_question_edited($saved->id);
        $question = \question_bank::load_question($saved->id);
        $this->assertTrue($question->incompatible);
        $this->assertSame([0, \question_state::$gradedwrong], $question->grade_response(['answer' => '{"p":{"1":{"x":1}}}']));
    }

    /**
     * Privacy metadata and preference export.
     */
    public function test_privacy(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertContains('orientation', privacy\provider::PREFERENCES);
        $collection = privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('qtype_timeline'));
        $this->assertCount(count(privacy\provider::PREFERENCES), $collection->get_collection());
        set_user_preference('qtype_timeline_timelinemode', 'hybrid', $user);
        privacy\provider::export_user_preferences((int)$user->id);
        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        $this->assertSame('hybrid', $writer->get_user_preferences('qtype_timeline')->timelinemode->value);
    }

    /**
     * Orientation is saved, exported, imported and forced to horizontal for causal graphs.
     */
    public function test_orientation(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $scale = $generator->create_question('timeline', 'scale', ['category' => $category->id, 'orientation' => 'auto']);
        $this->assertSame('auto', \question_bank::load_question($scale->id)->orientation);
        $this->assertStringContainsString('<orientation>auto</orientation>', $this->export([(int)$scale->id]));
        $causal = $generator->create_question('timeline', 'causal', ['category' => $category->id, 'orientation' => 'vertical']);
        $this->assertSame('horizontal', $DB->get_field('qtype_timeline_options', 'orientation', ['questionid' => $causal->id]));
        $odd = $generator->create_question('timeline', 'hybrid', ['category' => $category->id, 'orientation' => 'sideways']);
        $this->assertSame('horizontal', \question_bank::load_question($odd->id)->orientation);
    }

    /**
     * Importing a card that snapping keeps away from its target prints a warning but keeps the question.
     */
    public function test_import_warns_about_unreachable_cards(): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $saved = $generator->create_question('timeline', 'scale', ['category' => $category->id, 'minortickinterval' => '10']);
        $xml = $this->export([(int)$saved->id]);
        // Files from before 1.1.0 have no orientation.
        $xml = preg_replace('~<orientation>[^<]*</orientation>~', '', $xml);

        $format = new \qformat_xml();
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, $xml);
        $format->setCategory($category);
        $format->setContexts([\context::instance_by_id($category->contextid)]);
        $format->setCourse(get_site());
        $format->setFilename($file);
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        ob_start();
        $this->assertTrue($format->importpreprocess());
        $this->assertTrue($format->importprocess());
        $this->assertTrue($format->importpostprocess());
        $output = ob_get_clean();
        $this->assertStringContainsString('Declaration of Independence', $output);
        $this->assertStringNotContainsString('Storming of the Bastille', $output);
        $question = \question_bank::load_question((int)reset($format->questionids));
        $this->assertSame('horizontal', $question->orientation);
        [$fraction] = $question->grade_response($question->get_correct_response());
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-7);
    }
}
