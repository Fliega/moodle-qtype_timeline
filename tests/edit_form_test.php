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
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/timeline/edit_timeline_form.php');

#[CoversClass(\qtype_timeline_edit_form::class)]
/**
 * Tests for the validation rules of the editing form.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline_edit_form
 */
final class edit_form_test extends \advanced_testcase {
    /**
     * Validates a sample after some fields were changed.
     *
     * @param string $which Sample name.
     * @param array $changes Field => value, or "field.row" => value.
     * @return array Errors by element name.
     */
    private function validate(string $which, array $changes): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $form = \qtype_timeline_test_helper::get_question_editing_form(
            $category,
            \qtype_timeline_test_helper::question_data($which)
        );
        $data = (array)\qtype_timeline_test_helper::form_data($which);
        $data['category'] = $category->id . ',' . $category->contextid;
        foreach ($changes as $field => $value) {
            [$name, $row] = explode('.', $field) + [1 => null];
            if ($row === null) {
                $data[$name] = $value;
            } else {
                $data[$name][$row] = $value;
            }
        }
        return $form->validation($data, []);
    }

    /**
     * The samples are valid as they are.
     */
    public function test_samples_are_valid(): void {
        foreach (\qtype_timeline_test_helper::SAMPLES as $which) {
            $this->assertSame([], $this->validate($which, []), $which);
        }
    }

    /**
     * Every rule reports its error on the right element.
     *
     * @dataProvider invalid_provider
     * @param string $which Sample name.
     * @param array $changes Changed fields.
     * @param string $element Element with the error.
     * @param string $error String key of the error.
     */
    #[DataProvider('invalid_provider')]
    public function test_invalid_input(string $which, array $changes, string $element, string $error): void {
        $errors = $this->validate($which, $changes);
        $this->assertArrayHasKey($element, $errors);
        // Placeholders such as {$a} and {$a->nearest} match any text.
        $text = preg_replace('/\{\$a(->\w+)?\}/', '@@', get_string($error, 'qtype_timeline'));
        $pattern = preg_quote($text, '/');
        $this->assertMatchesRegularExpression('/^' . str_replace('@@', '.*', $pattern) . '$/', $errors[$element]);
    }

    /**
     * Invalid input.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'axis start missing' => ['scale', ['axismin' => ''], 'axismin', 'errorinvalidvalue'],
            'axis end not a date' => ['scale', ['axismax' => '1900-13'], 'axismax', 'errorinvalidvalue'],
            'axis reversed' => ['scale', ['axismax' => '1600'], 'axismax', 'erroraxisrange'],
            'tick zero' => ['scale', ['tickinterval' => '0'], 'tickinterval', 'errorpositive'],
            'too many ticks' => ['scale', ['tickinterval' => '0.1'], 'tickinterval', 'errortoomanyticks'],
            'step ticks not whole' => ['hybrid', ['tickinterval' => '2.5'], 'tickinterval', 'errorwholenumber'],
            'minor tick too large' => ['scale', ['minortickinterval' => '20'], 'minortickinterval', 'errorminortick'],
            'falloff negative' => ['scale', ['falloff' => '-1'], 'falloff', 'errornotnegative'],
            'target unreachable' => ['scale', ['minortickinterval' => '10', 'nodetarget.0' => '1776', 'nodetolerance.0' => '2'],
                'nodetarget[0]', 'errorunreachable'],
            'target outside' => ['scale', ['nodetarget.0' => '1950'], 'nodetarget[0]', 'errortargetrange'],
            'target missing' => ['scale', ['nodetarget.1' => ''], 'nodetarget[1]', 'errorinvalidvalue'],
            'tolerance text' => ['scale', ['nodetolerance.0' => 'x'], 'nodetolerance[0]', 'errornotnegative'],
            'weight negative' => ['scale', ['nodeweight.0' => '-2'], 'nodeweight[0]', 'errornotnegative'],
            'title missing' => ['scale', ['nodetitle.2' => ''], 'nodetitle[2]', 'errorcardtitle'],
            'one card left' => ['causal', ['nodetitle' => ['Only one']], 'nodetitle[0]', 'errornotenoughcards'],
            'lane without label' => ['swimlane', ['lanelabel.1' => ''], 'lanegroup[1]', 'errorlanelabel'],
            'lane twice' => ['swimlane', ['lanelabel.2' => 'politics'], 'lanegroup[2]', 'errorduplicatelane'],
            'lane colour' => ['swimlane', ['lanecolor.0' => 'red'], 'lanegroup[0]', 'errorcolor'],
            'one lane' => ['swimlane', ['lanelabel' => ['Politics']], 'lanegroup[0]', 'errornotenoughlanes'],
            'card without lane' => ['swimlane', ['nodelane.0' => 0], 'nodelane[0]', 'errorcardlane'],
            'arrow half filled' => ['causal', ['edgeto.0' => 0], 'edgegroup[0]', 'erroredgecards'],
            'arrow to itself' => ['causal', ['edgeto.0' => 1], 'edgegroup[0]', 'erroredgeself'],
            'arrow to distractor' => ['causal', ['edgeto.0' => 5], 'edgegroup[0]', 'erroredgedistractor'],
            'arrow twice' => ['causal', ['edgefrom.1' => 1, 'edgeto.1' => 2], 'edgegroup[1]', 'erroredgeduplicate'],
            'arrow label unknown' => ['causal', ['edgelabel.0' => 'Eats'], 'edgegroup[0]', 'erroredgelabel'],
            'arrow label not defined' => ['causal', ['relationtypes' => ''], 'edgegroup[0]', 'erroredgenolabels'],
            'arrow loop' => ['causal', ['edgefrom.2' => 3, 'edgeto.2' => 1], 'edgegroup[2]', 'erroredgecycle'],
            'no arrows' => ['causal', ['edgefrom' => [], 'edgeto' => [], 'edgelabel' => []], 'edgegroup[0]', 'errornoedges'],
            'weight share' => ['hybrid', ['axisweightpercent' => '120'], 'axisweightpercent', 'errorpercent'],
            'time not valid' => ['schedule', ['nodetarget.0' => '9.00'], 'nodetarget[0]', 'errorinvalidvalue'],
            'interval without unit' => ['schedule', ['tickinterval' => '1 year'], 'tickinterval', 'errorpositive'],
            'falloff without unit' => ['schedule', ['falloff' => '1 year'], 'falloff', 'errornotnegative'],
            'end before start' => ['schedule', ['nodetargetend.1' => '09:00'], 'nodetargetend[1]', 'errorendbeforestart'],
            'end equals start' => ['schedule', ['nodetargetend.1' => '10:00'], 'nodetargetend[1]', 'errorendbeforestart'],
            'end outside' => ['schedule', ['nodetargetend.1' => '19:00'], 'nodetargetend[1]', 'errortargetrange'],
            'end not valid' => ['schedule', ['nodetargetend.1' => 'noon'], 'nodetargetend[1]', 'errorinvalidvalue'],
            'end unreachable' => ['schedule', ['nodetargetend.2' => '13:20'], 'nodetargetend[2]', 'errorunreachable'],
            'end tolerance text' => ['schedule', ['nodeendtolerance.1' => 'soon'], 'nodeendtolerance[1]', 'errornotnegative'],
            'table not added' => ['scale', ['importtable' => "Card;1800"], 'importtable', 'importnotadded'],
            'end tolerance alone' => ['schedule', ['nodeendtolerance.3' => '5 min'], 'nodetargetend[3]',
                'errorendtolerancewithoutend'],
        ];
    }

    /**
     * Names of all samples.
     *
     * @return array
     */
    public static function sample_provider(): array {
        return array_combine(
            \qtype_timeline_test_helper::SAMPLES,
            array_map(static fn(string $which): array => [$which], \qtype_timeline_test_helper::SAMPLES)
        );
    }

    /**
     * The form shows the stored values of every row, not the usual ones.
     *
     * @dataProvider sample_provider
     * @param string $which Sample name.
     */
    #[DataProvider('sample_provider')]
    public function test_stored_values_are_shown(string $which): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = \qtype_timeline_test_helper::question_data($which);
        foreach (array_values($data->options->nodes) as $row => $node) {
            $node->weight = 2.5 + $row;
            $node->tolerance = $node->isdistractor ? 0 : 7 + $row;
        }
        foreach (array_values($data->options->edges) as $row => $edge) {
            $edge->weight = 0.5 + $row;
        }
        $expected = (new \qtype_timeline())->options_to_form_arrays($data);
        $checked = 0;
        $fields = ['lanelabel', 'nodedistractor', 'nodetarget', 'nodetolerance', 'nodetargetend', 'nodeendtolerance', 'nodelane',
            'nodeweight', 'edgegroup'];
        foreach ($fields as $field) {
            foreach ($expected->{$field === 'edgegroup' ? 'edgeweight' : $field} ?? [] as $row => $value) {
                $name = $field === 'lanelabel' ? 'lanegroup' : $field;
                $shown = $this->shown_values($data, "{$name}[{$row}]");
                $full = $field === 'edgegroup' ? "edgeweight[{$row}]" : "{$field}[{$row}]";
                $this->assertSame((string)$value, $shown[$full], $full);
                $checked++;
            }
        }
        $this->assertGreaterThan(20, $checked);
    }

    /**
     * A timeline without minor ticks stays without them. A causal map offers the usual values, should it get an axis.
     */
    public function test_no_minor_ticks_stay_none(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['schedule' => '', 'causal' => '1'] as $which => $expected) {
            $data = \qtype_timeline_test_helper::question_data($which);
            $data->options->minortickinterval = null;
            $this->assertSame(['minortickinterval' => $expected], $this->shown_values($data, 'minortickinterval'), $which);
        }
    }

    /**
     * Builds the editing form and returns the values of an element, or of the elements of a group.
     *
     * @param \stdClass $data Question data.
     * @param string $element Name of the element.
     * @return string[] Values by full name.
     */
    private function shown_values(\stdClass $data, string $element): array {
        $item = $this->element($data, $element);
        $values = [];
        foreach ($item instanceof \HTML_QuickForm_group ? $item->getElements() : [$item] as $part) {
            $value = $part->getValue();
            $values[$part->getName()] = (string)(is_array($value) ? reset($value) : $value);
        }
        return $values;
    }

    /**
     * Builds the editing form and returns the HTML of one of its elements.
     *
     * @param \stdClass $data Question data.
     * @param string $element Name of a list, or of a group that starts with one.
     * @return string
     */
    private function element_html(\stdClass $data, string $element): string {
        $item = $this->element($data, $element);
        // The list is the first element of a group.
        return ($item instanceof \HTML_QuickForm_group ? $item->getElements()[0] : $item)->toHtml();
    }

    /**
     * Builds the editing form and returns one of its elements.
     *
     * @param \stdClass $data Question data.
     * @param string $element Name of the element.
     * @return \HTML_QuickForm_element
     */
    private function element(\stdClass $data, string $element): \HTML_QuickForm_element {
        $data = clone $data;
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $context = \context::instance_by_id($category->contextid);
        unset($data->id);
        $data->category = $category->id;
        $data->contextid = $context->id;
        $data->formoptions = (object)['canmove' => true, 'cansaveasnew' => true, 'canedit' => true, 'repeatelements' => true];
        $contexts = new \core_question\local\bank\question_edit_contexts($context);
        $form = \question_bank::get_qtype('timeline')->create_editing_form('question.php', $data, $category, $contexts, true);
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        $form->set_data($data);
        return $property->getValue($form)->getElement($element);
    }

    /**
     * Card titles in the list for bulk changes are text, whether they come from the request or from the question.
     */
    public function test_card_titles_are_escaped_in_the_bulk_list(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $markup = '</option></select><img src=x onerror=1>';

        $data = \qtype_timeline_test_helper::question_data('scale');
        reset($data->options->nodes)->title = $markup;
        $html = $this->element_html($data, 'bulkcards');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString(s($markup), $html);
        $this->assertStringContainsString('Storming of the Bastille', $html);

        $_GET['nodetitle'] = [$markup, ['nested' => $markup], 'Plain card'];
        try {
            $html = $this->element_html(\qtype_timeline_test_helper::question_data('scale'), 'bulkcards');
        } finally {
            unset($_GET['nodetitle']);
        }
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString(s($markup), $html);
        $this->assertStringContainsString('Plain card', $html);
        $this->assertStringNotContainsString('Storming of the Bastille', $html);
    }

    /**
     * Names of arrow label presets and lane labels in messages are text.
     */
    public function test_preset_names_and_lane_labels_are_escaped(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('labelpresets', 'Food & drink: eats | is eaten by', 'qtype_timeline');
        $html = $this->element_html(\qtype_timeline_test_helper::question_data('causal'), 'presetgroup');
        $this->assertStringContainsString('>Food &amp; drink</option>', $html);

        $errors = $this->validate('swimlane', ['lanelabel.0' => '<img src=x', 'lanelabel.2' => '<img src=x']);
        $this->assertStringContainsString('&lt;img src=x', $errors['lanegroup[2]']);
        $this->assertStringNotContainsString('<img', $errors['lanegroup[2]']);
    }

    /**
     * Titles and labels with a "<" pass the form as they were typed, and an arrow still finds its label.
     */
    public function test_signs_in_titles_and_labels(): void {
        $changes = ['nodetitle.0' => 'Low if p<0.05 & n<30', 'relationtypes' => "p<0.05\nInhibits", 'edgelabel.0' => 'p<0.05',
            'edgelabel.1' => 'Inhibits', 'edgelabel.2' => 'Inhibits'];
        $this->assertSame([], $this->validate('causal', $changes));
        $form = \qtype_timeline_test_helper::get_question_editing_form(
            $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category(),
            \qtype_timeline_test_helper::question_data('causal')
        );
        $types = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form)->_types;
        foreach (['nodetitle[0]', 'relationtypes', 'edgelabel[0]'] as $field) {
            $this->assertSame('p<0.05', clean_param('p<0.05', $types[$field]), $field);
        }
        // Nothing is left of a title that is only markup.
        $this->assertArrayHasKey('nodetitle[0]', $this->validate('scale', ['nodetitle.0' => '<b></b>']));
    }
}
