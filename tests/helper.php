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

/**
 * Test helper for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/timeline/questiontype.php');

/**
 * Builds sample timeline questions for tests and the question generator.
 *
 * Each sample is described once as a spec and turned into question data
 * (database shape), form data (editing form shape) or a question object.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return self::SAMPLES;
    }

    /** @var string[] Names of the sample questions. */
    public const SAMPLES = ['scale', 'swimlane', 'causal', 'hybrid', 'schedule'];

    /**
     * Spec of a sample question.
     *
     * Cards are [title, target, tolerance, lane, distractor, end, end tolerance]; the last three are optional.
     *
     * @param string $which Sample name.
     * @return array
     */
    public static function spec(string $which): array {
        $rules = ['falloff' => 10, 'lanemultiplier' => 0.5, 'orderfallback' => false, 'ordercredit' => 0.4,
            'labelmultiplier' => 0.5, 'transitive' => false, 'transitivecredit' => 0.5, 'distractorpenalty' => 0.25];
        switch ($which) {
            case 'swimlane':
                return [
                    'name' => 'Cold War to the web', 'text' => 'Place each event in its track.',
                    'options' => ['timelinemode' => 'swimlane', 'axistype' => 'date', 'axismin' => '1950', 'axismax' => '2000',
                        'axisunit' => '', 'tickinterval' => '10', 'minortickinterval' => '1', 'snaptoticks' => 1],
                    'rules' => $rules,
                    'lanes' => [['Politics', '#4f6d7a'], ['Science', '#7a4f6d'], ['Culture', '']],
                    'cards' => [
                        ['Fall of the Berlin Wall', '1989', 1, 1],
                        ['First web page', '1991', 1, 2],
                        ['Moon landing', '1969', 0, 2],
                        ['Woodstock festival', '1969', 0, 3],
                    ],
                    'labels' => [], 'edges' => [],
                ];
            case 'causal':
                return [
                    'name' => 'Blutzuckerregulation', 'text' => 'Connect the steps of blood glucose regulation.',
                    'options' => ['timelinemode' => 'causal', 'axistype' => 'none', 'axismin' => '', 'axismax' => '',
                        'axisunit' => '', 'tickinterval' => '', 'minortickinterval' => '', 'snaptoticks' => 0],
                    'rules' => ['transitive' => true] + $rules,
                    'lanes' => [],
                    'cards' => [
                        ['High blood glucose', '', 0, 0],
                        ['Insulin release', '', 0, 0],
                        ['Glucose uptake by cells', '', 0, 0],
                        ['Glucagon release', '', 0, 0],
                        ['Bile secretion', '', 0, 0, true],
                    ],
                    'labels' => ['Activates (+)', 'Inhibits (-)'],
                    'edges' => [[1, 2, 'Activates (+)'], [2, 3, 'Activates (+)'], [2, 4, 'Inhibits (-)']],
                ];
            case 'schedule':
                return [
                    'name' => 'Conference day', 'text' => 'Place each session at its time.',
                    'options' => ['timelinemode' => 'scale', 'axistype' => 'datetime', 'axismin' => '08:00', 'axismax' => '18:00',
                        'axisunit' => '', 'tickinterval' => '1 h', 'minortickinterval' => '15 min', 'snaptoticks' => 1],
                    'rules' => ['falloff' => 30, 'intervalscoring' => 'ends'] + $rules,
                    'lanes' => [],
                    'cards' => [
                        ['Stand-up', '09:00', '0', 0, false, '09:15', '0'],
                        ['Workshop', '10:00', '15 min', 0, false, '12:00', '15 min'],
                        ['Lunch break', '12:30', '0', 0, false, '13:30', '0'],
                        ['Release', '16:00', '0', 0],
                        ['Night shift', '', 0, 0, true],
                    ],
                    'labels' => [], 'edges' => [],
                ];
            case 'hybrid':
                return [
                    'name' => 'Outbreak timeline', 'text' => 'Place the events and connect causes with effects.',
                    'options' => ['timelinemode' => 'hybrid', 'axistype' => 'steps', 'axismin' => '1', 'axismax' => '30',
                        'axisunit' => 'Day', 'tickinterval' => '5', 'minortickinterval' => '1', 'snaptoticks' => 1,
                        'axisweightpercent' => 60],
                    'rules' => $rules,
                    'lanes' => [],
                    'cards' => [
                        ['Index case', '1', 0, 0],
                        ['Market closure', '10', 1, 0],
                        ['Peak of cases', '18', 1, 0],
                        ['Vaccination starts', '25', 0, 0],
                    ],
                    'labels' => ['Direct cause', 'Contributing factor'],
                    'edges' => [[1, 3, 'Direct cause'], [2, 3, 'Contributing factor'], [3, 4, 'Direct cause']],
                ];
            default:
                return [
                    'name' => 'Age of revolutions', 'text' => 'Place each event on the timeline.',
                    'options' => ['timelinemode' => 'scale', 'axistype' => 'date', 'axismin' => '1700', 'axismax' => '1900',
                        'axisunit' => '', 'tickinterval' => '20', 'minortickinterval' => '1', 'snaptoticks' => 1],
                    'rules' => $rules,
                    'lanes' => [],
                    'cards' => [
                        ['Declaration of Independence', '1776', 1, 0],
                        ['Storming of the Bastille', '1789', 1, 0],
                        ['Congress of Vienna', '1815', 2, 0],
                        ['Treaty of Lisbon', '', 0, 0, true],
                    ],
                    'labels' => [], 'edges' => [],
                ];
        }
    }

    /**
     * Form data as submitted by the editing form.
     *
     * @param string $which Sample name.
     * @return stdClass
     */
    public static function form_data(string $which): stdClass {
        $spec = self::spec($which);
        $form = new stdClass();
        $form->name = $spec['name'];
        $form->questiontext = ['text' => $spec['text'], 'format' => FORMAT_HTML];
        $form->generalfeedback = ['text' => '', 'format' => FORMAT_HTML];
        $form->defaultmark = 1;
        $form->penalty = 0.3333333;
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        foreach ($spec['options'] as $key => $value) {
            $form->$key = $value;
        }
        $form->shufflecards = 0;
        foreach ($spec['rules'] as $key => $value) {
            $form->$key = is_bool($value) ? (int)$value : (string)$value;
        }
        foreach ($spec['lanes'] as $row => [$label, $color]) {
            $form->lanelabel[$row] = $label;
            $form->lanecolor[$row] = $color;
        }
        foreach ($spec['cards'] as $row => $card) {
            $form->nodetitle[$row] = $card[0];
            $form->nodecontent[$row] = ['text' => '', 'format' => FORMAT_HTML];
            $form->nodedistractor[$row] = empty($card[4]) ? 0 : 1;
            $form->nodetarget[$row] = $card[1];
            $form->nodetolerance[$row] = (string)$card[2];
            $form->nodetargetend[$row] = $card[5] ?? '';
            $form->nodeendtolerance[$row] = $card[6] ?? '';
            $form->nodelane[$row] = $card[3];
            $form->nodeweight[$row] = '1';
            $form->nodelayoutx[$row] = $spec['options']['timelinemode'] === 'causal' ? (string)(0.15 + 0.2 * $row) : '';
            $form->nodelayouty[$row] = $spec['options']['timelinemode'] === 'causal' ? '0.5' : '';
            $form->nodefeedback[$row] = ['text' => $row === 1 ? 'Check the decade.' : '', 'format' => FORMAT_HTML];
        }
        $form->relationtypes = implode("\n", $spec['labels']);
        foreach ($spec['edges'] as $row => [$from, $to, $label]) {
            $form->edgefrom[$row] = $from;
            $form->edgeto[$row] = $to;
            $form->edgelabel[$row] = $label;
            $form->edgeweight[$row] = '1';
            $form->edgefeedback[$row] = $row === 0 ? 'This is the first link of the chain.' : '';
        }
        $form->correctfeedback = ['text' => 'Well done.', 'format' => FORMAT_HTML];
        $form->partiallycorrectfeedback = ['text' => 'Parts are right.', 'format' => FORMAT_HTML];
        $form->incorrectfeedback = ['text' => 'Not quite.', 'format' => FORMAT_HTML];
        $form->shownumcorrect = 1;
        $form->hint = [
            ['text' => 'Start with the earliest event.', 'format' => FORMAT_HTML],
            ['text' => 'Check each card against its neighbours.', 'format' => FORMAT_HTML],
        ];
        $form->hintclearwrong = [0, 1];
        $form->hintshownumcorrect = [1, 1];
        return $form;
    }

    /**
     * Form data of a sample as the visual editor sends it.
     *
     * @param string $which Sample name.
     * @param array $changes Field => value, or "field.row" => value.
     * @return string JSON.
     */
    public static function form_json(string $which, array $changes = []): string {
        $data = (array)self::form_data($which);
        foreach ($changes as $field => $value) {
            [$name, $row] = explode('.', $field) + [1 => null];
            if ($row === null) {
                $data[$name] = $value;
            } else {
                $data[$name][$row] = $value;
            }
        }
        $flat = [];
        foreach ($data as $name => $value) {
            if (!is_array($value)) {
                $flat[$name] = (string)$value;
                continue;
            }
            foreach ($value as $row => $item) {
                if (is_array($item)) {
                    $flat["{$name}[{$row}][text]"] = (string)($item['text'] ?? '');
                } else {
                    $flat["{$name}[{$row}]"] = (string)$item;
                }
            }
        }
        return json_encode($flat);
    }


    /**
     * Question data in the shape returned by get_question_options(), without a database.
     *
     * @param string $which Sample name.
     * @return stdClass
     */
    public static function question_data(string $which): stdClass {
        $spec = self::spec($which);
        $form = self::form_data($which);
        $q = new stdClass();
        test_question_maker::initialise_question_data($q);
        $q->qtype = 'timeline';
        $q->name = $spec['name'];
        $q->questiontext = $spec['text'];
        $q->contextid = context_system::instance()->id;
        $q->generalfeedback = '';
        $q->generalfeedbackformat = FORMAT_HTML;
        $options = (object)$spec['options'];
        $options->shufflecards = 0;
        $percent = (float)($spec['options']['axisweightpercent'] ?? 100);
        $options->axisweight = $options->timelinemode === 'causal' ? 0 : $percent / 100;
        $options->causalweight = $options->timelinemode === 'causal' ? 1 : 1 - $percent / 100;
        $options->relationtypes = $spec['labels'] ? json_encode($spec['labels']) : null;
        $options->gradingconfig = json_encode($spec['rules']);
        $options->correctfeedback = 'Well done.';
        $options->correctfeedbackformat = FORMAT_HTML;
        $options->partiallycorrectfeedback = 'Parts are right.';
        $options->partiallycorrectfeedbackformat = FORMAT_HTML;
        $options->incorrectfeedback = 'Not quite.';
        $options->incorrectfeedbackformat = FORMAT_HTML;
        $options->shownumcorrect = 1;
        $options->lanes = [];
        foreach ($spec['lanes'] as $row => [$label, $color]) {
            $options->lanes[100 + $row] = (object)['id' => 100 + $row, 'label' => $label, 'colorhex' => $color,
                'sortorder' => $row + 1];
        }
        $axis = \qtype_timeline\local\axis::from_options($options);
        $options->nodes = [];
        foreach ($spec['cards'] as $row => $card) {
            $options->nodes[200 + $row] = (object)[
                'id' => 200 + $row, 'sortorder' => $row + 1, 'title' => $card[0], 'content' => '',
                'contentformat' => FORMAT_HTML, 'isdistractor' => empty($card[4]) ? 0 : 1,
                'targetpos' => \qtype_timeline\local\axis::parse_value($axis->type, $card[1]),
                'tolerance' => \qtype_timeline\local\axis::parse_interval($axis->type, (string)$card[2]) ?? 0,
                'targetend' => \qtype_timeline\local\axis::parse_value($axis->type, $card[5] ?? ''),
                'endtolerance' => \qtype_timeline\local\axis::parse_interval($axis->type, $card[6] ?? '') ?? 0,
                'laneid' => $card[3] ? 100 + $card[3] - 1 : null,
                'layoutx' => $form->nodelayoutx[$row] === '' ? null : $form->nodelayoutx[$row],
                'layouty' => $form->nodelayouty[$row] === '' ? null : $form->nodelayouty[$row],
                'weight' => 1, 'feedback' => $form->nodefeedback[$row]['text'], 'feedbackformat' => FORMAT_HTML,
            ];
        }
        $options->edges = [];
        foreach ($spec['edges'] as $row => [$from, $to, $label]) {
            $options->edges[300 + $row] = (object)['id' => 300 + $row, 'fromnodeid' => 199 + $from,
                'tonodeid' => 199 + $to, 'relationshiptype' => $label, 'weight' => 1,
                'feedback' => $form->edgefeedback[$row]];
        }
        $q->options = $options;
        $q->hints = [
            1 => (object)['id' => 1, 'questionid' => 0, 'hint' => 'Start with the earliest event.', 'hintformat' => FORMAT_HTML,
                'shownumcorrect' => 1, 'clearwrong' => 0, 'options' => null],
            2 => (object)['id' => 2, 'questionid' => 0, 'hint' => 'Check each card against its neighbours.',
                'hintformat' => FORMAT_HTML, 'shownumcorrect' => 1, 'clearwrong' => 1, 'options' => null],
        ];
        return $q;
    }

    /**
     * Form data for the question generator: scale sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_form_data_scale() {
        return self::form_data('scale');
    }

    /**
     * Form data for the question generator: swimlane sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_form_data_swimlane() {
        return self::form_data('swimlane');
    }

    /**
     * Form data for the question generator: causal sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_form_data_causal() {
        return self::form_data('causal');
    }

    /**
     * Form data for the question generator: hybrid sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_form_data_hybrid() {
        return self::form_data('hybrid');
    }

    /**
     * Form data for the question generator: schedule sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_form_data_schedule() {
        return self::form_data('schedule');
    }

    /**
     * Question data: scale sample.
     *
     * @return stdClass
     */
    public function get_timeline_question_data_scale() {
        return self::question_data('scale');
    }

    /**
     * Question object for a sample.
     *
     * @param string $which Sample name.
     * @return qtype_timeline_question
     */
    public static function make(string $which): qtype_timeline_question {
        question_bank::load_question_definition_classes('timeline');
        $question = (new qtype_timeline())->make_question(self::question_data($which));
        return $question;
    }

    /**
     * A version of the scale sample with other cards, for regrading.
     *
     * The cards of the sample have the keys 1 to 4 (as after the upgrade):
     * 1 Declaration of Independence, 2 Storming of the Bastille, 3 Congress of
     * Vienna, 4 the distractor. A new card "Louisiana Purchase" (1803) has the key "knew".
     *
     * @param string[] $keys Keys of the cards of the new version, in order.
     * @return qtype_timeline_question
     */
    public static function make_scale_version(array $keys): qtype_timeline_question {
        question_bank::load_question_definition_classes('timeline');
        $data = self::question_data('scale');
        $nodes = [];
        foreach (array_values($data->options->nodes) as $index => $node) {
            $node->cardkey = (string)($index + 1);
            $nodes[$node->cardkey] = $node;
        }
        $nodes['knew'] = (object)['id' => 290, 'title' => 'Louisiana Purchase', 'content' => '', 'contentformat' => FORMAT_HTML,
            'isdistractor' => 0, 'targetpos' => 1803, 'tolerance' => 1, 'targetend' => null, 'endtolerance' => 0, 'laneid' => null,
            'layoutx' => null, 'layouty' => null, 'weight' => 1, 'feedback' => '', 'feedbackformat' => FORMAT_HTML,
            'cardkey' => 'knew'];
        $data->options->nodes = [];
        foreach ($keys as $index => $key) {
            $node = clone $nodes[$key];
            $node->sortorder = $index + 1;
            $data->options->nodes[$node->id] = $node;
        }
        return (new qtype_timeline())->make_question($data);
    }

    /**
     * Question object: scale sample.
     *
     * @return qtype_timeline_question
     */
    public function make_timeline_question_scale() {
        return self::make('scale');
    }

    /**
     * Question object: swimlane sample.
     *
     * @return qtype_timeline_question
     */
    public function make_timeline_question_swimlane() {
        return self::make('swimlane');
    }

    /**
     * Question object: causal sample.
     *
     * @return qtype_timeline_question
     */
    public function make_timeline_question_causal() {
        return self::make('causal');
    }

    /**
     * Question object: schedule sample.
     *
     * @return qtype_timeline_question
     */
    public function make_timeline_question_schedule() {
        return self::make('schedule');
    }

    /**
     * Question object: hybrid sample.
     *
     * @return qtype_timeline_question
     */
    public function make_timeline_question_hybrid() {
        return self::make('hybrid');
    }
}
