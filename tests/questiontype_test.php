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
 * @copyright  2026 Fliega {@link http://fliega.com}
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
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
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
     * Files of the cards go with their question. The upgrade removes those that earlier versions left behind.
     */
    public function test_files_of_deleted_questions(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/question/type/timeline/db/upgrade.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $deleted = $this->create('scale');
        $kept = $this->create('scale');
        $contextid = (int)$DB->get_field('question_categories', 'contextid', ['id' => $deleted->category]);
        $fs = get_file_storage();
        $add = function (int $itemid) use ($fs, $contextid): void {
            foreach (['nodecontent', 'nodefeedback'] as $area) {
                $fs->create_file_from_string(['contextid' => $contextid, 'component' => 'qtype_timeline', 'filearea' => $area,
                    'itemid' => $itemid, 'filepath' => '/', 'filename' => 'rocket.txt'], 'x');
            }
        };
        $files = fn(): array => array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT itemid FROM {files} WHERE component = 'qtype_timeline' ORDER BY itemid"
        ));
        $nodes = fn(int $id): array => array_map('intval', $DB->get_fieldset_select(
            'qtype_timeline_nodes',
            'id',
            'questionid = ? ORDER BY id',
            [$id]
        ));
        array_map($add, [...$nodes($deleted->id), ...$nodes($kept->id)]);
        question_delete_question($deleted->id);
        $this->assertSame($nodes($kept->id), $files());

        $add(max($nodes($kept->id)) + 1000);
        $this->assertNotSame($nodes($kept->id), $files());
        set_config('version', 2027010101, 'qtype_timeline');
        ob_start();
        $this->assertTrue(xmldb_qtype_timeline_upgrade(2027010101));
        ob_end_clean();
        $this->assertSame($nodes($kept->id), $files());
    }

    /**
     * Cards keep their keys when an author edits or reorders them; new cards get new keys.
     */
    public function test_card_keys_follow_their_cards(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('scale');
        $keys = $DB->get_fieldset_select('qtype_timeline_nodes', 'cardkey', 'questionid = ? ORDER BY sortorder', [$saved->id]);
        $this->assertCount(4, array_unique($keys));
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^k[0-9a-f]{10}$/', $key);
        }

        $qtype = new \qtype_timeline();
        $form = $qtype->options_to_form_arrays(\question_bank::load_question_data($saved->id));
        $this->assertSame($keys, $form->nodekey);
        // The author swaps the first two cards, drops the third and adds one; a copied key is not reused.
        $form = \qtype_timeline_test_helper::form_data('scale');
        $form->nodekey = [$keys[1], $keys[0], '', $keys[3], $keys[0]];
        [$form->nodetitle[0], $form->nodetitle[1]] = [$form->nodetitle[1], $form->nodetitle[0]];
        [$form->nodetarget[0], $form->nodetarget[1]] = [$form->nodetarget[1], $form->nodetarget[0]];
        $form->nodetitle[2] = '';
        $form->nodetitle[4] = 'Battle of Waterloo';
        $form->nodetarget[4] = '1815';
        $contextid = (int)$DB->get_field('question_categories', 'contextid', ['id' => $saved->category]);
        $form->context = \context::instance_by_id($contextid);
        foreach ((array)$form as $field => $value) {
            $saved->$field = $value;
        }
        $saved->context = $form->context;
        $qtype->save_question_options($saved);
        \question_bank::notify_question_edited($saved->id);

        $question = \question_bank::load_question($saved->id);
        $this->assertSame([$keys[1], $keys[0], $keys[3]], [$question->cards[1]->key, $question->cards[2]->key,
            $question->cards[3]->key]);
        $this->assertNotContains($question->cards[4]->key, $keys);
        $this->assertSame('Battle of Waterloo', $question->cards[4]->title);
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
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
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
            $this->assertMatchesRegularExpression('~<key>k[0-9a-f]{10}</key>~', $xml);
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
        $this->assertSame([1, 2, 3, 4, 5, 'arrow1', 'arrow2', 'arrow3', 'extraarrows'], array_keys($responses));
        $this->assertArrayHasKey('distractorok', $responses[5]);
        $this->assertSame(['drawn', 'wronglabel', 'reversed', 'missing'], array_keys($responses['arrow2']));
        $scale = $qtype->get_possible_responses(\qtype_timeline_test_helper::question_data('scale'));
        $this->assertSame([1, 2, 3, 4], array_keys($scale));
        $this->assertSame(['correct', 'wronglane', 'early', 'late', 'misplaced', 'unplaced'], array_keys($scale[1]));
        // The statistics report escapes the texts itself.
        $data = \qtype_timeline_test_helper::question_data('scale');
        reset($data->options->nodes)->title = 'Water & salt';
        $this->assertStringStartsWith('Water & salt: ', reset($qtype->get_possible_responses($data)[1])->responseclass);
        // Every class the question reports has a possible response.
        $question = \qtype_timeline_test_helper::make('scale');
        $answer = ['answer' => json_encode(['p' => ['1' => ['x' => 1700], '2' => ['x' => 1850], '4' => ['x' => 1800]]])];
        $classes = array_map(fn($c) => $c->responseclassid, $question->classify_response($answer));
        $this->assertSame([1 => 'early', 2 => 'late', 3 => 'unplaced', 4 => 'distractorplaced'], $classes);
        foreach ($classes as $part => $class) {
            $this->assertArrayHasKey($class, $scale[$part]);
        }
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

    /**
     * Titles, lanes and labels keep a "<" from the form to the page of the student, and lose their tags.
     */
    public function test_signs_in_titles(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $form = \qtype_timeline_test_helper::form_data('hybrid');
        $form->nodetitle[0] = '<b>Low</b> if p<0.05 & n<30';
        $form->lanelabel = ['Na<135', 'Na<145'];
        $form->nodelane = [2, 1, 1, 1];
        $form->relationtypes = "p<0.05\nx<y";
        $form->edgelabel = ['x<y', 'p<0.05', 'x<y'];
        $form->category = $category->id . ',' . $category->contextid;
        $saved = \question_bank::get_qtype('timeline')->save_question((object)['category' => $category->id, 'qtype' => 'timeline',
            'createdby' => 2, 'modifiedby' => 2], $form);
        $titles = $DB->get_fieldset_select('qtype_timeline_nodes', 'title', 'questionid = ? AND sortorder = 1', [$saved->id]);
        $this->assertSame(['Low if p<0.05 & n<30'], $titles);

        $question = \question_bank::load_question($saved->id);
        $this->assertSame(['x<y', 'p<0.05', 'x<y'], array_column($question->links, 'label'));
        $data = \question_bank::load_question_data($saved->id);
        $parts = (new \qtype_timeline())->get_possible_responses($data);
        $this->assertStringStartsWith('Low if p<0.05 & n<30: ', reset($parts[1])->responseclass);

        $quba = \question_engine::make_questions_usage_by_activity('qtype_timeline', \context_system::instance());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($question, 1);
        $quba->start_all_questions();
        $quba->process_action($slot, ['answer' => '{"p":{"1":{"x":9}}}']);
        $quba->finish_all_questions();
        $options = new \question_display_options();
        $options->context = \context_system::instance();
        $html = $quba->render_question($slot, $options);
        $this->assertSame(1, preg_match('/data-config="([^"]*)"/', $html, $matches));
        $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);
        $this->assertContains('Low if p<0.05 & n<30', array_column($config['cards'], 'title'));
        $this->assertSame(['Na<135', 'Na<145'], array_column($config['lanes'], 'label'));
        $this->assertSame(['p<0.05', 'x<y'], $config['labels']);
        // In the list of the results and in the right answer.
        $text = html_to_text($html, 0, false);
        $this->assertGreaterThanOrEqual(2, substr_count($text, 'Low if p<0.05 & n<30'));
        $this->assertStringContainsString('(Na<145)', $text);
    }
}
