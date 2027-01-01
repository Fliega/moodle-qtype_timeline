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
 * Editing form for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use qtype_timeline\grading\scoring;
use qtype_timeline\local\axis;
use qtype_timeline\local\form_tools;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\label_presets;
use qtype_timeline\local\mode;
use qtype_timeline\local\orientation;
use qtype_timeline\local\plain_text;
use qtype_timeline\local\starter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/timeline/questiontype.php');

/**
 * Editing form for timeline questions.
 *
 * Every value lives in ordinary form fields (one row per card, lane and
 * arrow), so the form works and validates without JavaScript. The visual
 * editor in amd/src/author_timeline.js draws the same data on the canvas and
 * writes every drag, tolerance handle and arrow straight back into these
 * fields.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline_edit_form extends question_edit_form {
    /** @var int Card rows shown for a new question. */
    private const START_CARDS = 4;

    /** @var int Lane rows shown for a new question. */
    private const START_LANES = 3;

    /** @var int Arrow rows shown for a new question. */
    private const START_EDGES = 3;

    /** @var string[] Fields the authoring tools read, besides the repeated card, lane and arrow fields. */
    private const TOOL_FIELDS = ['name', 'questiontext', 'axisweightpercent', 'relationtypes', 'importtable', 'starter',
        'labelpreset', 'bulkcards', 'bulktolerance', 'bulklane', 'bulkweight', 'lanelabel', 'lanecolor', 'nodetitle',
        'nodecontent', 'nodedistractor', 'nodetarget', 'nodetolerance', 'nodetargetend', 'nodeendtolerance', 'nodelane',
        'nodeweight', 'nodelayoutx', 'nodelayouty', 'nodekey', 'nodefeedback', 'edgefrom', 'edgeto', 'edgelabel', 'edgeweight',
        'edgefeedback'];

    /** @var form_tools|null Result of the authoring tool whose button was pressed. */
    private ?form_tools $tools = null;

    #[\Override]
    public function qtype() {
        return 'timeline';
    }

    #[\Override]
    protected function definition_inner($mform) {
        $this->tools = $this->run_tools();
        $this->add_layout_fields($mform);
        $this->add_import_fields($mform);
        $this->add_canvas_editor($mform);
        $this->add_lane_fields($mform);
        $this->add_card_fields($mform);
        $this->add_bulk_fields($mform);
        $this->add_edge_fields($mform);
        $this->add_grading_fields($mform);
        $this->add_combined_feedback_fields(true);
        $this->add_interactive_settings(true, true);
        if ($this->tools) {
            // Constants win over the submitted values, so the form shows what the tool made of them.
            $mform->setConstants($this->tools->changes);
        }
    }

    /**
     * Runs the authoring tool whose button was pressed, if any.
     *
     * @return form_tools|null
     */
    private function run_tools(): ?form_tools {
        foreach (form_tools::BUTTONS as $button) {
            $this->_form->registerNoSubmitButton($button);
        }
        foreach (form_tools::BUTTONS as $button) {
            if ((string)$this->optional_param($button, '', PARAM_RAW) === '') {
                continue;
            }
            $fields = array_merge(qtype_timeline::OPTION_FIELDS, qtype_timeline::GRADING_FIELDS, self::TOOL_FIELDS);
            $data = [];
            foreach ($fields as $field) {
                $value = $this->optional_param($field, null, PARAM_RAW);
                if ($value !== null) {
                    $data[$field] = $value;
                }
            }
            return (new form_tools($data, qtype_timeline::max_cards(), qtype_timeline::max_lanes()))->run($button);
        }
        return null;
    }

    #[\Override]
    public function optional_param($name, $default, $type) {
        $value = parent::optional_param($name, $default, $type);
        if (isset($this->tools->rows[$name])) {
            // A tool that adds cards, lanes or arrows needs more rows than were submitted.
            return max((int)$value, $this->tools->rows[$name]);
        }
        return $value;
    }

    /**
     * Messages of the tool that ran, for the section of its button.
     *
     * @param MoodleQuickForm $mform Form.
     * @param string $section Form header name.
     */
    private function add_tool_messages(MoodleQuickForm $mform, string $section): void {
        global $OUTPUT;
        if (!$this->tools || !in_array($section, form_tools::SECTIONS, true)) {
            return;
        }
        $html = '';
        foreach ($this->tools->messages as $message) {
            $html .= $OUTPUT->notification(s($message['text']), $message['type'], false);
        }
        foreach (form_tools::BUTTONS as $button) {
            if (form_tools::SECTIONS[$button] === $section && $this->optional_param($button, '', PARAM_RAW) !== '') {
                $mform->addElement('static', $section . 'messages', '', $html);
                $mform->setExpanded($section);
                return;
            }
        }
    }

    /**
     * Sample questions and the card table import.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_import_fields(MoodleQuickForm $mform): void {
        global $OUTPUT;
        $mform->addElement('header', 'importheader', get_string('importheader', 'qtype_timeline'));
        $mform->setExpanded('importheader', empty($this->question->id), true);
        $this->add_tool_messages($mform, 'importheader');

        if (empty($this->question->id)) {
            $mform->addGroup([
                $mform->createElement('select', 'starter', get_string('starter', 'qtype_timeline'), starter::menu()),
                $mform->createElement('submit', 'applystarter', get_string('applystarter', 'qtype_timeline')),
            ], 'startergroup', get_string('starter', 'qtype_timeline'), ' ', false);
            $mform->addHelpButton('startergroup', 'starter', 'qtype_timeline');
        }

        $mform->addElement('textarea', 'importtable', get_string('importtable', 'qtype_timeline'), [
            'rows' => 6,
            'cols' => 70,
            'class' => 'qtype_timeline-importtable font-monospace',
            'placeholder' => get_string('importplaceholder', 'qtype_timeline'),
        ]);
        $mform->setType('importtable', PARAM_RAW);
        $mform->addHelpButton('importtable', 'importtable', 'qtype_timeline');
        $mform->addElement('static', 'importfile', '', $OUTPUT->render_from_template('qtype_timeline/import_file', [
            'uniqid' => html_writer::random_id('qtype_timeline-importfile'),
        ]));
        $mform->addGroup([
            $mform->createElement('submit', 'importcheck', get_string('importcheck', 'qtype_timeline')),
            $mform->createElement('submit', 'importadd', get_string('importadd', 'qtype_timeline')),
        ], 'importbuttons', '', ' ', false);
        if ($this->tools?->table) {
            $mform->addElement(
                'static',
                'importpreview',
                get_string('importpreview', 'qtype_timeline'),
                $this->render_preview($this->tools->table)
            );
        }
    }

    /**
     * Preview of a checked card table.
     *
     * @param \qtype_timeline\local\card_table $table Table.
     * @return string HTML.
     */
    private function render_preview(\qtype_timeline\local\card_table $table): string {
        global $OUTPUT;
        $lanes = (array)$this->optional_param('lanelabel', [], PARAM_RAW);
        $rows = [];
        foreach ($table->rows as $row) {
            $lane = $row['lanenumber'] ? ($table->newlanes[$row['lanenumber']] ?? $lanes[$row['lanenumber'] - 1] ?? '') : '';
            $rows[] = [
                'line' => $row['line'],
                'title' => $row['title'],
                'position' => $row['distractor'] ? '' : $row['position'],
                'end' => $row['distractor'] ? '' : $row['end'],
                'tolerance' => $row['distractor'] ? '' : $row['tolerance'],
                'lane' => is_scalar($lane) ? (string)$lane : '',
                'newlane' => isset($table->newlanes[$row['lanenumber']]),
                'distractor' => (bool)$row['distractor'],
                'errors' => $row['errors'],
                'ok' => !$row['errors'],
            ];
        }
        return $OUTPUT->render_from_template('qtype_timeline/import_preview', [
            'rows' => $rows,
            'hasrows' => (bool)$rows,
            'errors' => $table->errors,
        ]);
    }

    /**
     * Tools for several cards at once.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_bulk_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'bulkheader', get_string('bulkheader', 'qtype_timeline'));
        $this->add_tool_messages($mform, 'bulkheader');
        $mform->addElement('static', 'bulkintro', '', get_string('bulkintro', 'qtype_timeline'));

        $titles = (array)$this->optional_param('nodetitle', [], PARAM_RAW);
        if (!$titles) {
            foreach (array_values($this->question->options->nodes ?? []) as $row => $node) {
                $titles[$row] = $node->title;
            }
        }
        $titles = array_replace($titles, $this->tools->changes['nodetitle'] ?? []);
        $cards = [];
        foreach ($titles as $row => $title) {
            // Option texts are printed as HTML, and the title may come straight from the request.
            $title = is_scalar($title) ? trim((string)$title) : '';
            if ($title !== '') {
                $cards[(int)$row + 1] = get_string(
                    'cardnumbertitle',
                    'qtype_timeline',
                    ['number' => (int)$row + 1, 'title' => s($title)]
                );
            }
        }
        $select = $mform->addElement(
            'select',
            'bulkcards',
            get_string('bulkcards', 'qtype_timeline'),
            $cards,
            ['size' => min(8, max(3, count($cards)))]
        );
        $select->setMultiple(true);
        $mform->setType('bulkcards', PARAM_INT);

        $mform->addElement('text', 'bulktolerance', get_string('cardtolerance', 'qtype_timeline'), ['size' => 8]);
        $mform->setType('bulktolerance', PARAM_RAW_TRIMMED);
        $mform->hideIf('bulktolerance', 'timelinemode', 'eq', mode::CAUSAL);
        $lanes = [-1 => get_string('bulkkeep', 'qtype_timeline'), 0 => get_string('nolane', 'qtype_timeline')];
        for ($i = 1; $i <= qtype_timeline::max_lanes(); $i++) {
            $lanes[$i] = get_string('lanenumber', 'qtype_timeline', $i);
        }
        $mform->addElement('select', 'bulklane', get_string('cardlane', 'qtype_timeline'), $lanes);
        $mform->setType('bulklane', PARAM_INT);
        $mform->setDefault('bulklane', -1);
        $mform->hideIf('bulklane', 'timelinemode', 'eq', mode::SCALE);
        $mform->hideIf('bulklane', 'timelinemode', 'eq', mode::CAUSAL);
        $mform->addElement('text', 'bulkweight', get_string('cardweight', 'qtype_timeline'), ['size' => 5]);
        $mform->setType('bulkweight', PARAM_RAW_TRIMMED);
        $mform->addGroup([
            $mform->createElement('submit', 'bulkapply', get_string('bulkapply', 'qtype_timeline')),
            $mform->createElement('submit', 'sortcards', get_string('sortcards', 'qtype_timeline')),
        ], 'bulkbuttons', '', ' ', false);
    }

    /**
     * Mode and axis settings.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_layout_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'layoutheader', get_string('layoutheader', 'qtype_timeline'));
        $mform->setExpanded('layoutheader');

        $modes = [];
        foreach (mode::ALL as $mode) {
            $modes[$mode] = get_string('mode' . $mode, 'qtype_timeline');
        }
        $mform->addElement('select', 'timelinemode', get_string('timelinemode', 'qtype_timeline'), $modes);
        $mform->addHelpButton('timelinemode', 'timelinemode', 'qtype_timeline');
        $mform->setDefault('timelinemode', $this->get_default_value(
            'timelinemode',
            get_config('qtype_timeline', 'defaultmode') ?: mode::SCALE
        ));

        $types = [];
        foreach (qtype_timeline::AXIS_TYPES as $type) {
            $types[$type] = get_string('axistype' . $type, 'qtype_timeline');
        }
        $mform->addElement('select', 'axistype', get_string('axistype', 'qtype_timeline'), $types);
        $mform->addHelpButton('axistype', 'axistype', 'qtype_timeline');
        $mform->setDefault('axistype', $this->get_default_value('axistype', axis::TYPE_DATE));

        foreach (['axismin', 'axismax', 'axisunit', 'tickinterval', 'minortickinterval'] as $field) {
            $mform->addElement('text', $field, get_string($field, 'qtype_timeline'), ['size' => 14, 'maxlength' => 30]);
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->addHelpButton($field, $field, 'qtype_timeline');
        }
        $mform->setDefault('axismin', '1700');
        $mform->setDefault('axismax', '1900');
        $mform->setDefault('tickinterval', '20');
        $mform->setDefault('minortickinterval', '1');
        $mform->hideIf('axisunit', 'axistype', 'eq', axis::TYPE_DATE);
        $mform->hideIf('axisunit', 'axistype', 'eq', axis::TYPE_DATETIME);

        $mform->addElement('advcheckbox', 'snaptoticks', get_string('snaptoticks', 'qtype_timeline'));
        $mform->addHelpButton('snaptoticks', 'snaptoticks', 'qtype_timeline');
        $mform->setDefault('snaptoticks', $this->get_default_value('snaptoticks', 1));

        $orientations = [];
        foreach (orientation::ALL as $orientation) {
            $orientations[$orientation] = get_string('orientation' . $orientation, 'qtype_timeline');
        }
        $mform->addElement('select', 'orientation', get_string('orientation', 'qtype_timeline'), $orientations);
        $mform->addHelpButton('orientation', 'orientation', 'qtype_timeline');
        $mform->setDefault('orientation', $this->get_default_value('orientation', orientation::HORIZONTAL));

        $axisfields = ['axistype', 'axismin', 'axismax', 'axisunit', 'tickinterval', 'minortickinterval', 'snaptoticks',
            'orientation'];
        foreach ($axisfields as $field) {
            $mform->hideIf($field, 'timelinemode', 'eq', mode::CAUSAL);
        }

        $mform->addElement('advcheckbox', 'shufflecards', get_string('shufflecards', 'qtype_timeline'));
        $mform->addHelpButton('shufflecards', 'shufflecards', 'qtype_timeline');
        $mform->setDefault('shufflecards', $this->get_default_value('shufflecards', 1));
    }

    /**
     * The visual canvas editor (progressive enhancement of the fields below it).
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_canvas_editor(MoodleQuickForm $mform): void {
        global $PAGE, $OUTPUT;
        $mform->addElement('header', 'canvasheader', get_string('canvasheader', 'qtype_timeline'));
        $mform->setExpanded('canvasheader');
        $html = $OUTPUT->render_from_template('qtype_timeline/author_canvas', [
            'uniqid' => html_writer::random_id('qtype_timeline-author'),
            'contextid' => $this->context->id,
            'maxcards' => qtype_timeline::max_cards(),
            'maxlanes' => qtype_timeline::max_lanes(),
            'editable' => true,
            'author' => true,
            'hasedges' => true,
            'hasperiods' => true,
        ]);
        $mform->addElement('static', 'canvaseditor', '', $html);
        $PAGE->requires->js_call_amd('qtype_timeline/author_timeline', 'init');
    }

    /**
     * Swimlane rows.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_lane_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'lanesheader', get_string('lanesheader', 'qtype_timeline'));
        $mform->addElement('static', 'lanesintro', '', get_string('lanesintro', 'qtype_timeline'));
        $mform->hideIf('lanesintro', 'timelinemode', 'eq', mode::SCALE);
        $mform->hideIf('lanesintro', 'timelinemode', 'eq', mode::CAUSAL);

        $group = [
            $mform->createElement(
                'text',
                'lanelabel',
                get_string('lanelabel', 'qtype_timeline'),
                ['size' => 30, 'maxlength' => 255]
            ),
            $mform->createElement(
                'text',
                'lanecolor',
                get_string('lanecolor', 'qtype_timeline'),
                ['size' => 8, 'maxlength' => 7, 'placeholder' => '#4f6d7a']
            ),
        ];
        $repeated = [$mform->createElement('group', 'lanegroup', get_string('lanen', 'qtype_timeline'), $group, ' ', false)];
        $options = [
            'lanelabel' => ['type' => PARAM_RAW_TRIMMED],
            'lanecolor' => ['type' => PARAM_RAW_TRIMMED],
            'lanegroup' => ['hideif' => ['timelinemode', 'eq', mode::SCALE]],
        ];
        $count = max(self::START_LANES, count($this->question->options->lanes ?? []));
        $count = min($count, qtype_timeline::max_lanes());
        $this->repeat_elements(
            $repeated,
            $count,
            $options,
            'numlanes',
            'addlanes',
            2,
            get_string('addlanes', 'qtype_timeline'),
            true
        );
        // A second hide rule for the causal mode, added after the repeat so it applies to every row.
        for ($i = 0; $i < $this->repeat_count('numlanes', $count, 2); $i++) {
            if ($mform->elementExists("lanegroup[{$i}]")) {
                $mform->hideIf("lanegroup[{$i}]", 'timelinemode', 'eq', mode::CAUSAL);
            }
        }
    }

    /**
     * Card rows.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_card_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'cardsheader', get_string('cardsheader', 'qtype_timeline'));
        $mform->setExpanded('cardsheader');

        $lanes = [0 => get_string('nolane', 'qtype_timeline')];
        for ($i = 1; $i <= qtype_timeline::max_lanes(); $i++) {
            $lanes[$i] = get_string('lanenumber', 'qtype_timeline', $i);
        }
        $editoroptions = ['rows' => 3] + $this->editoroptions;
        $repeated = [
            $mform->createElement('static', 'cardheading', ''),
            $mform->createElement(
                'text',
                'nodetitle',
                get_string('cardtitle', 'qtype_timeline'),
                ['size' => 50, 'maxlength' => 255]
            ),
            $mform->createElement(
                'editor',
                'nodecontent',
                get_string('cardcontent', 'qtype_timeline'),
                ['rows' => 3],
                $editoroptions
            ),
            $mform->createElement('advcheckbox', 'nodedistractor', get_string('isdistractor', 'qtype_timeline')),
            $mform->createElement('text', 'nodetarget', get_string('cardtarget', 'qtype_timeline'), ['size' => 14]),
            $mform->createElement('text', 'nodetolerance', get_string('cardtolerance', 'qtype_timeline'), ['size' => 8]),
            $mform->createElement('text', 'nodetargetend', get_string('cardtargetend', 'qtype_timeline'), ['size' => 14]),
            $mform->createElement('text', 'nodeendtolerance', get_string('cardendtolerance', 'qtype_timeline'), ['size' => 8]),
            $mform->createElement('select', 'nodelane', get_string('cardlane', 'qtype_timeline'), $lanes),
            $mform->createElement('text', 'nodeweight', get_string('cardweight', 'qtype_timeline'), ['size' => 5]),
            $mform->createElement('hidden', 'nodelayoutx', ''),
            $mform->createElement('hidden', 'nodelayouty', ''),
            $mform->createElement('hidden', 'nodekey', ''),
            $mform->createElement(
                'editor',
                'nodefeedback',
                get_string('cardfeedback', 'qtype_timeline'),
                ['rows' => 2],
                $editoroptions
            ),
        ];
        $options = [
            'nodetitle' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['cardtitle', 'qtype_timeline']],
            'nodecontent' => ['type' => PARAM_RAW],
            'nodedistractor' => ['helpbutton' => ['isdistractor', 'qtype_timeline']],
            'nodetarget' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['cardtarget', 'qtype_timeline'],
                'hideif' => ['nodedistractor', 'checked']],
            'nodetolerance' => ['type' => PARAM_RAW_TRIMMED, 'default' => '0',
                'helpbutton' => ['cardtolerance', 'qtype_timeline'], 'hideif' => ['nodedistractor', 'checked']],
            'nodetargetend' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['cardtargetend', 'qtype_timeline'],
                'hideif' => ['nodedistractor', 'checked']],
            'nodeendtolerance' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['cardendtolerance', 'qtype_timeline'],
                'hideif' => ['nodedistractor', 'checked']],
            'nodelane' => ['type' => PARAM_INT, 'hideif' => ['nodedistractor', 'checked']],
            'nodeweight' => ['type' => PARAM_RAW_TRIMMED, 'default' => '1',
                'helpbutton' => ['cardweight', 'qtype_timeline'], 'hideif' => ['nodedistractor', 'checked']],
            'nodelayoutx' => ['type' => PARAM_RAW_TRIMMED],
            'nodelayouty' => ['type' => PARAM_RAW_TRIMMED],
            'nodekey' => ['type' => PARAM_ALPHANUM],
            'nodefeedback' => ['type' => PARAM_RAW],
        ];
        $count = max(self::START_CARDS, count($this->question->options->nodes ?? []));
        $count = min($count, qtype_timeline::max_cards());
        $this->repeat_elements(
            $repeated,
            $count,
            $options,
            'numcards',
            'addcards',
            3,
            get_string('addcards', 'qtype_timeline'),
            true
        );
        for ($i = 0; $i < $this->repeat_count('numcards', $count, 3); $i++) {
            if ($mform->elementExists("cardheading[{$i}]")) {
                // Repeated elements only replace the row number in labels, not in static text.
                $mform->getElement("cardheading[{$i}]")->setText(html_writer::tag(
                    'h4',
                    get_string('cardn', 'qtype_timeline', $i + 1),
                    ['class' => 'qtype_timeline-cardheading h6 mt-3 mb-0']
                ));
            }
            foreach (['nodetarget', 'nodetolerance', 'nodetargetend', 'nodeendtolerance'] as $field) {
                if ($mform->elementExists("{$field}[{$i}]")) {
                    $mform->hideIf("{$field}[{$i}]", 'timelinemode', 'eq', mode::CAUSAL);
                }
            }
            if ($mform->elementExists("nodelane[{$i}]")) {
                $mform->hideIf("nodelane[{$i}]", 'timelinemode', 'eq', mode::SCALE);
                $mform->hideIf("nodelane[{$i}]", 'timelinemode', 'eq', mode::CAUSAL);
            }
        }
    }

    /**
     * Relationship labels and arrow rows.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_edge_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'edgesheader', get_string('edgesheader', 'qtype_timeline'));

        $mform->addElement(
            'textarea',
            'relationtypes',
            get_string('relationtypes', 'qtype_timeline'),
            ['rows' => 3, 'cols' => 40]
        );
        $mform->setType('relationtypes', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('relationtypes', 'relationtypes', 'qtype_timeline');
        $mform->hideIf('relationtypes', 'timelinemode', 'eq', mode::SCALE);
        $mform->hideIf('relationtypes', 'timelinemode', 'eq', mode::SWIMLANE);
        $this->add_tool_messages($mform, 'edgesheader');
        $presets = array_keys(label_presets::all());
        if ($presets) {
            $mform->addGroup([
                $mform->createElement(
                    'select',
                    'labelpreset',
                    get_string('labelpreset', 'qtype_timeline'),
                    array_combine($presets, array_map('s', $presets))
                ),
                $mform->createElement('submit', 'applypreset', get_string('applypreset', 'qtype_timeline')),
            ], 'presetgroup', get_string('labelpreset', 'qtype_timeline'), ' ', false);
            $mform->addHelpButton('presetgroup', 'labelpreset', 'qtype_timeline');
            $mform->hideIf('presetgroup', 'timelinemode', 'eq', mode::SCALE);
            $mform->hideIf('presetgroup', 'timelinemode', 'eq', mode::SWIMLANE);
        }

        $cards = [0 => get_string('choosecard', 'qtype_timeline')];
        for ($i = 1; $i <= qtype_timeline::max_cards(); $i++) {
            $cards[$i] = get_string('cardnumber', 'qtype_timeline', $i);
        }
        $group = [
            $mform->createElement('select', 'edgefrom', get_string('edgefrom', 'qtype_timeline'), $cards),
            $mform->createElement('static', 'edgearrow', '', '&rarr;'),
            $mform->createElement('select', 'edgeto', get_string('edgeto', 'qtype_timeline'), $cards),
            $mform->createElement(
                'text',
                'edgelabel',
                get_string('edgelabel', 'qtype_timeline'),
                ['size' => 18, 'maxlength' => 255, 'placeholder' => get_string('edgelabel', 'qtype_timeline')]
            ),
            $mform->createElement(
                'text',
                'edgeweight',
                get_string('edgeweight', 'qtype_timeline'),
                ['size' => 4, 'placeholder' => '1']
            ),
            $mform->createElement(
                'text',
                'edgefeedback',
                get_string('edgefeedback', 'qtype_timeline'),
                ['size' => 30, 'maxlength' => 1000, 'placeholder' => get_string('edgefeedback', 'qtype_timeline')]
            ),
        ];
        $repeated = [$mform->createElement('group', 'edgegroup', get_string('edgen', 'qtype_timeline'), $group, ' ', false)];
        $options = [
            'edgefrom' => ['type' => PARAM_INT],
            'edgeto' => ['type' => PARAM_INT],
            'edgelabel' => ['type' => PARAM_RAW_TRIMMED],
            'edgeweight' => ['type' => PARAM_RAW_TRIMMED, 'default' => '1'],
            'edgefeedback' => ['type' => PARAM_RAW_TRIMMED],
            'edgegroup' => ['hideif' => ['timelinemode', 'eq', mode::SCALE], 'helpbutton' => ['edgen', 'qtype_timeline']],
        ];
        $count = max(self::START_EDGES, count($this->question->options->edges ?? []));
        $this->repeat_elements(
            $repeated,
            $count,
            $options,
            'numedges',
            'addedges',
            3,
            get_string('addedges', 'qtype_timeline'),
            true
        );
        for ($i = 0; $i < $this->repeat_count('numedges', $count, 3); $i++) {
            if ($mform->elementExists("edgegroup[{$i}]")) {
                $mform->hideIf("edgegroup[{$i}]", 'timelinemode', 'eq', mode::SWIMLANE);
            }
        }
    }

    /**
     * Grading rules.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_grading_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'gradingheader', get_string('gradingheader', 'qtype_timeline'));
        $defaults = grading_config::defaults();
        $fractions = [];
        foreach (range(0, 100, 5) as $percent) {
            $fractions[(string)($percent / 100)] = $percent . '%';
        }

        $mform->addElement('text', 'axisweightpercent', get_string('axisweightpercent', 'qtype_timeline'), ['size' => 5]);
        $mform->setType('axisweightpercent', PARAM_RAW_TRIMMED);
        $mform->setDefault('axisweightpercent', '60');
        $mform->addHelpButton('axisweightpercent', 'axisweightpercent', 'qtype_timeline');
        foreach ([mode::SCALE, mode::SWIMLANE, mode::CAUSAL] as $mode) {
            $mform->hideIf('axisweightpercent', 'timelinemode', 'eq', $mode);
        }

        $mform->addElement('text', 'falloff', get_string('falloff', 'qtype_timeline'), ['size' => 8]);
        $mform->setType('falloff', PARAM_RAW_TRIMMED);
        $mform->setDefault('falloff', '0');
        $mform->addHelpButton('falloff', 'falloff', 'qtype_timeline');
        $mform->hideIf('falloff', 'timelinemode', 'eq', mode::CAUSAL);

        $scorings = [];
        foreach ([grading_config::INTERVAL_ENDS, grading_config::INTERVAL_OVERLAP] as $name) {
            $scorings[$name] = get_string('intervalscoring' . $name, 'qtype_timeline');
        }
        $mform->addElement('select', 'intervalscoring', get_string('intervalscoring', 'qtype_timeline'), $scorings);
        $mform->addHelpButton('intervalscoring', 'intervalscoring', 'qtype_timeline');
        $mform->hideIf('intervalscoring', 'timelinemode', 'eq', mode::CAUSAL);

        $this->add_scoring_fields($mform);

        $mform->addElement('select', 'lanemultiplier', get_string('lanemultiplier', 'qtype_timeline'), $fractions);
        $mform->setDefault('lanemultiplier', (string)$defaults->lanemultiplier);
        $mform->addHelpButton('lanemultiplier', 'lanemultiplier', 'qtype_timeline');
        $mform->hideIf('lanemultiplier', 'timelinemode', 'eq', mode::SCALE);
        $mform->hideIf('lanemultiplier', 'timelinemode', 'eq', mode::CAUSAL);

        $mform->addElement('advcheckbox', 'orderfallback', get_string('orderfallback', 'qtype_timeline'));
        $mform->addHelpButton('orderfallback', 'orderfallback', 'qtype_timeline');
        $mform->hideIf('orderfallback', 'timelinemode', 'eq', mode::CAUSAL);
        $mform->addElement('select', 'ordercredit', get_string('ordercredit', 'qtype_timeline'), $fractions);
        $mform->setDefault('ordercredit', (string)$defaults->ordercredit);
        $mform->hideIf('ordercredit', 'orderfallback', 'notchecked');
        $mform->hideIf('ordercredit', 'timelinemode', 'eq', mode::CAUSAL);

        $mform->addElement('select', 'labelmultiplier', get_string('labelmultiplier', 'qtype_timeline'), $fractions);
        $mform->setDefault('labelmultiplier', (string)$defaults->labelmultiplier);
        $mform->addHelpButton('labelmultiplier', 'labelmultiplier', 'qtype_timeline');
        $mform->addElement('advcheckbox', 'transitive', get_string('transitive', 'qtype_timeline'));
        $mform->addHelpButton('transitive', 'transitive', 'qtype_timeline');
        $mform->addElement('select', 'transitivecredit', get_string('transitivecredit', 'qtype_timeline'), $fractions);
        $mform->setDefault('transitivecredit', (string)$defaults->transitivecredit);
        $mform->hideIf('transitivecredit', 'transitive', 'notchecked');
        foreach (['labelmultiplier', 'transitive', 'transitivecredit'] as $field) {
            $mform->hideIf($field, 'timelinemode', 'eq', mode::SCALE);
            $mform->hideIf($field, 'timelinemode', 'eq', mode::SWIMLANE);
        }

        $mform->addElement('select', 'distractorpenalty', get_string('distractorpenalty', 'qtype_timeline'), $fractions);
        $mform->setDefault('distractorpenalty', (string)$defaults->distractorpenalty);
        $mform->addHelpButton('distractorpenalty', 'distractorpenalty', 'qtype_timeline');
    }

    /**
     * Scoring strategy choices, with a notice when the saved question names a strategy this site does not know.
     *
     * @param MoodleQuickForm $mform Form.
     */
    protected function add_scoring_fields(MoodleQuickForm $mform): void {
        global $OUTPUT;
        $stored = grading_config::from_json($this->question->options->gradingconfig ?? null);
        $unknown = scoring::unknown($stored, mode::clean($this->question->options->timelinemode ?? null));
        if ($unknown && !empty($this->question->id)) {
            $mform->addElement('static', 'unknownscoring', '', $OUTPUT->notification(
                get_string('unknownscoringform', 'qtype_timeline', implode(', ', array_map('s', $unknown))),
                'warning',
                false
            ));
        }
        $axisnames = [];
        foreach (scoring::axis_names() as $name) {
            $axisnames[$name] = get_string('axisscoring' . $name, 'qtype_timeline');
        }
        $mform->addElement('select', 'axisscoring', get_string('axisscoring', 'qtype_timeline'), $axisnames);
        $mform->addHelpButton('axisscoring', 'axisscoring', 'qtype_timeline');
        $mform->hideIf('axisscoring', 'timelinemode', 'eq', mode::CAUSAL);

        $graphnames = [];
        foreach (scoring::graph_names() as $name) {
            $graphnames[$name] = get_string('graphscoring' . $name, 'qtype_timeline');
        }
        $mform->addElement('select', 'graphscoring', get_string('graphscoring', 'qtype_timeline'), $graphnames);
        $mform->addHelpButton('graphscoring', 'graphscoring', 'qtype_timeline');
        $mform->hideIf('graphscoring', 'timelinemode', 'eq', mode::SCALE);
        $mform->hideIf('graphscoring', 'timelinemode', 'eq', mode::SWIMLANE);
    }

    /**
     * Number of rows a repeated block will have after the current request.
     *
     * @param string $hiddenname Name of the repeat count hidden field.
     * @param int $default Rows at start.
     * @param int $add Rows added by the "add more" button.
     * @return int
     */
    private function repeat_count(string $hiddenname, int $default, int $add): int {
        $count = optional_param($hiddenname, $default, PARAM_INT);
        $addname = ['numlanes' => 'addlanes', 'numcards' => 'addcards', 'numedges' => 'addedges'][$hiddenname];
        if (optional_param($addname, '', PARAM_TEXT) !== '') {
            $count += $add;
        }
        return $count;
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        $question = $this->data_preprocessing_combined_feedback($question, true);
        $question = $this->data_preprocessing_hints($question, true, true);

        if (empty($question->options) || !empty($question->options->incompatible) || !isset($question->options->nodes)) {
            return $question;
        }
        foreach (qtype_timeline::OPTION_FIELDS as $field) {
            $question->$field = $question->options->$field ?? null;
        }
        if (mode::has_axis(mode::clean($question->timelinemode))) {
            // No minor ticks: without a value the form would show its default.
            $question->minortickinterval = (string)$question->minortickinterval;
        }
        $qtype = new qtype_timeline();
        $arrays = $qtype->options_to_form_arrays($question);
        foreach ((array)$arrays as $field => $value) {
            $question->$field = $value;
        }
        // The default of a repeated field is kept under its full name, such as nodeweight[0], and wins over the list of stored
        // values. So these values need their full names too, or the form shows the default and saving stores it.
        foreach (['nodetolerance', 'nodeweight', 'edgeweight'] as $field) {
            foreach ($arrays->$field ?? [] as $row => $value) {
                $question->{"{$field}[{$row}]"} = $value;
            }
        }
        // Card editors need draft file areas.
        foreach ($arrays->nodeid ?? [] as $row => $nodeid) {
            foreach (['nodecontent', 'nodefeedback'] as $field) {
                $draftid = file_get_submitted_draft_itemid("{$field}[{$row}]");
                $value = $question->{$field}[$row];
                $value['text'] = file_prepare_draft_area(
                    $draftid,
                    $this->context->id,
                    'qtype_timeline',
                    $field,
                    $nodeid,
                    $this->fileoptions,
                    $value['text']
                );
                $value['itemid'] = $draftid;
                $question->{$field}[$row] = $value;
            }
        }
        unset($question->nodeid);
        return $question;
    }

    #[\Override]
    public function validation($fromform, $files) {
        $errors = parent::validation($fromform, $files);
        if (trim((string)($fromform['importtable'] ?? '')) !== '') {
            $errors['importtable'] = get_string('importnotadded', 'qtype_timeline');
        }
        $mode = mode::clean($fromform['timelinemode'] ?? null);
        $hasaxis = mode::has_axis($mode);
        $type = $fromform['axistype'] ?? axis::TYPE_NUMERIC;
        $min = $max = null;

        if ($hasaxis) {
            $min = axis::parse_value($type, (string)($fromform['axismin'] ?? ''));
            $max = axis::parse_value($type, (string)($fromform['axismax'] ?? ''));
            if ($min === null) {
                $errors['axismin'] = get_string('errorinvalidvalue', 'qtype_timeline', $this->value_hint($type));
            }
            if ($max === null) {
                $errors['axismax'] = get_string('errorinvalidvalue', 'qtype_timeline', $this->value_hint($type));
            }
            if ($min !== null && $max !== null && $max <= $min) {
                $errors['axismax'] = get_string('erroraxisrange', 'qtype_timeline');
            }
            $tick = axis::parse_interval($type, (string)($fromform['tickinterval'] ?? ''));
            if ($tick === null || $tick <= 0) {
                $errors['tickinterval'] = get_string('errorpositive', 'qtype_timeline');
            } else if ($min !== null && $max !== null && $max > $min && ($max - $min) / $tick > axis::MAX_TICKS) {
                $errors['tickinterval'] = get_string('errortoomanyticks', 'qtype_timeline', axis::MAX_TICKS);
            } else if ($type === axis::TYPE_STEPS && floor($tick) != $tick) {
                $errors['tickinterval'] = get_string('errorwholenumber', 'qtype_timeline');
            }
            $minorraw = trim((string)($fromform['minortickinterval'] ?? ''));
            if ($minorraw !== '') {
                $minor = axis::parse_interval($type, $minorraw);
                if ($minor === null || $minor <= 0) {
                    $errors['minortickinterval'] = get_string('errorpositive', 'qtype_timeline');
                } else if ($tick && $minor >= $tick) {
                    $errors['minortickinterval'] = get_string('errorminortick', 'qtype_timeline');
                } else if ($min !== null && $max !== null && $max > $min && ($max - $min) / $minor > axis::MAX_TICKS * 10) {
                    $errors['minortickinterval'] = get_string('errortoomanyticks', 'qtype_timeline', axis::MAX_TICKS * 10);
                }
            }
            $falloff = trim((string)($fromform['falloff'] ?? '0'));
            if ($falloff !== '' && axis::parse_interval($type, $falloff) === null) {
                $errors['falloff'] = get_string('errornotnegative', 'qtype_timeline');
            }
        }

        // Lanes.
        $lanerows = [];
        if (mode::has_lanes($mode)) {
            $seen = [];
            foreach (($fromform['lanelabel'] ?? []) as $row => $label) {
                $label = trim(plain_text::clean((string)$label));
                $color = trim((string)($fromform['lanecolor'][$row] ?? ''));
                if ($label === '') {
                    if ($color !== '') {
                        $errors["lanegroup[{$row}]"] = get_string('errorlanelabel', 'qtype_timeline');
                    }
                    continue;
                }
                if (isset($seen[core_text::strtolower($label)])) {
                    $errors["lanegroup[{$row}]"] = get_string('errorduplicatelane', 'qtype_timeline', s($label));
                }
                $seen[core_text::strtolower($label)] = true;
                if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                    $errors["lanegroup[{$row}]"] = get_string('errorcolor', 'qtype_timeline');
                }
                $lanerows[$row + 1] = $label;
            }
            if ($mode === mode::SWIMLANE && count($lanerows) < 2) {
                $errors['lanegroup[0]'] = get_string('errornotenoughlanes', 'qtype_timeline');
            }
        }

        // Cards. Whether they reach their targets can only be judged on a valid axis.
        $axisvalid = $hasaxis && !array_intersect_key($errors, array_flip(
            ['axismin', 'axismax', 'tickinterval', 'minortickinterval']
        ));
        $axis = $axisvalid ? axis::from_options((object)$fromform) : null;
        $cardrows = [];
        $realcards = 0;
        foreach (($fromform['nodetitle'] ?? []) as $row => $title) {
            $title = trim(plain_text::clean((string)$title));
            $content = trim(strip_tags((string)($fromform['nodecontent'][$row]['text'] ?? '')));
            $distractor = !empty($fromform['nodedistractor'][$row]);
            if ($title === '') {
                if ($content !== '' || trim((string)($fromform['nodetarget'][$row] ?? '')) !== '') {
                    $errors["nodetitle[{$row}]"] = get_string('errorcardtitle', 'qtype_timeline');
                }
                continue;
            }
            $cardrows[$row + 1] = ['title' => $title, 'distractor' => $distractor];
            if ($distractor) {
                continue;
            }
            $realcards++;
            if ($hasaxis) {
                $target = axis::parse_value($type, (string)($fromform['nodetarget'][$row] ?? ''));
                if ($target === null) {
                    $errors["nodetarget[{$row}]"] = get_string('errorinvalidvalue', 'qtype_timeline', $this->value_hint($type));
                } else if ($min !== null && $max !== null && ($target < $min || $target > $max)) {
                    $errors["nodetarget[{$row}]"] = get_string('errortargetrange', 'qtype_timeline');
                }
                $tolerance = trim((string)($fromform['nodetolerance'][$row] ?? ''));
                $distance = $tolerance === '' ? 0.0 : axis::parse_interval($type, $tolerance);
                if ($distance === null) {
                    $errors["nodetolerance[{$row}]"] = get_string('errornotnegative', 'qtype_timeline');
                } else if ($axis && !isset($errors["nodetarget[{$row}]"]) && !$axis->is_reachable($target, $distance)) {
                    $errors["nodetarget[{$row}]"] = $this->unreachable_error($axis, $target);
                }
                $start = isset($errors["nodetarget[{$row}]"]) ? null : $target;
                $errors += $this->validate_card_end($fromform, $row, $type, $axis, $start, [$min, $max]);
            }
            $weight = trim((string)($fromform['nodeweight'][$row] ?? ''));
            if ($weight !== '' && axis::parse_interval(axis::TYPE_NUMERIC, $weight) === null) {
                $errors["nodeweight[{$row}]"] = get_string('errornotnegative', 'qtype_timeline');
            }
            $lane = (int)($fromform['nodelane'][$row] ?? 0);
            if ($mode === mode::SWIMLANE && !isset($lanerows[$lane])) {
                $errors["nodelane[{$row}]"] = get_string('errorcardlane', 'qtype_timeline');
            } else if ($mode === mode::HYBRID && $lane && !isset($lanerows[$lane])) {
                $errors["nodelane[{$row}]"] = get_string('errorcardlane', 'qtype_timeline');
            }
        }
        if ($realcards < 2) {
            $errors['nodetitle[0]'] = get_string('errornotenoughcards', 'qtype_timeline');
        }
        if (count($cardrows) > qtype_timeline::max_cards()) {
            $errors['nodetitle[0]'] = get_string('errortoomanycards', 'qtype_timeline', qtype_timeline::max_cards());
        }

        // Arrows.
        if (mode::has_edges($mode)) {
            $labels = qtype_timeline::clean_labels($fromform['relationtypes'] ?? '');
            $seen = [];
            $graph = [];
            foreach (($fromform['edgefrom'] ?? []) as $row => $from) {
                $from = (int)$from;
                $to = (int)($fromform['edgeto'][$row] ?? 0);
                $label = trim(plain_text::clean((string)($fromform['edgelabel'][$row] ?? '')));
                $field = "edgegroup[{$row}]";
                if (!$from && !$to) {
                    if ($label !== '') {
                        $errors[$field] = get_string('erroredgecards', 'qtype_timeline');
                    }
                    continue;
                }
                if (!$from || !$to || !isset($cardrows[$from]) || !isset($cardrows[$to])) {
                    $errors[$field] = get_string('erroredgecards', 'qtype_timeline');
                    continue;
                }
                if ($from === $to) {
                    $errors[$field] = get_string('erroredgeself', 'qtype_timeline');
                    continue;
                }
                if ($cardrows[$from]['distractor'] || $cardrows[$to]['distractor']) {
                    $errors[$field] = get_string('erroredgedistractor', 'qtype_timeline');
                    continue;
                }
                if (isset($seen["{$from}>{$to}"])) {
                    $errors[$field] = get_string('erroredgeduplicate', 'qtype_timeline');
                    continue;
                }
                if ($labels && !in_array($label, $labels, true)) {
                    $errors[$field] = get_string('erroredgelabel', 'qtype_timeline');
                    continue;
                }
                if (!$labels && $label !== '') {
                    $errors[$field] = get_string('erroredgenolabels', 'qtype_timeline');
                    continue;
                }
                $weight = trim((string)($fromform['edgeweight'][$row] ?? ''));
                if ($weight !== '' && axis::parse_interval(axis::TYPE_NUMERIC, $weight) === null) {
                    $errors[$field] = get_string('errornotnegative', 'qtype_timeline');
                    continue;
                }
                if ($this->reachable($graph, $to, $from)) {
                    $errors[$field] = get_string('erroredgecycle', 'qtype_timeline');
                    continue;
                }
                $seen["{$from}>{$to}"] = true;
                $graph[$from][] = $to;
            }
            if (!$seen && !isset($errors['edgegroup[0]'])) {
                $errors['edgegroup[0]'] = get_string('errornoedges', 'qtype_timeline');
            }
            if ($mode === mode::HYBRID) {
                $percent = str_replace(',', '.', trim((string)($fromform['axisweightpercent'] ?? '')));
                if (!is_numeric($percent) || $percent < 0 || $percent > 100) {
                    $errors['axisweightpercent'] = get_string('errorpercent', 'qtype_timeline');
                }
            }
        }
        return $errors;
    }

    /**
     * Checks the end of a duration card.
     *
     * @param array $fromform Submitted data.
     * @param int $row Card row.
     * @param string $type Axis type.
     * @param axis|null $axis Axis, null when its settings are not valid.
     * @param float|null $target Valid target of the card, null when it has none.
     * @param array $range Lower and upper bound of the axis (null when not valid).
     * @return array Errors keyed by field.
     */
    private function validate_card_end(array $fromform, int $row, string $type, ?axis $axis, ?float $target, array $range): array {
        $raw = trim((string)($fromform['nodetargetend'][$row] ?? ''));
        $toleranceraw = trim((string)($fromform['nodeendtolerance'][$row] ?? ''));
        if ($raw === '') {
            return $toleranceraw === '' || $toleranceraw === '0' ? []
                : ["nodetargetend[{$row}]" => get_string('errorendtolerancewithoutend', 'qtype_timeline')];
        }
        $end = axis::parse_value($type, $raw);
        [$min, $max] = $range;
        if ($end === null) {
            return ["nodetargetend[{$row}]" => get_string('errorinvalidvalue', 'qtype_timeline', $this->value_hint($type))];
        }
        if ($min !== null && $max !== null && ($end < $min || $end > $max)) {
            return ["nodetargetend[{$row}]" => get_string('errortargetrange', 'qtype_timeline')];
        }
        if ($target !== null && $end <= $target) {
            return ["nodetargetend[{$row}]" => get_string('errorendbeforestart', 'qtype_timeline')];
        }
        $distance = $toleranceraw === '' ? 0.0 : axis::parse_interval($type, $toleranceraw);
        if ($distance === null) {
            return ["nodeendtolerance[{$row}]" => get_string('errornotnegative', 'qtype_timeline')];
        }
        if ($axis && !$axis->is_reachable($end, $distance)) {
            return ["nodetargetend[{$row}]" => $this->unreachable_error($axis, $end)];
        }
        return [];
    }

    /**
     * Error for a target on which no card can land, with the ways to repair it.
     *
     * @param axis $axis Axis.
     * @param float $target Target.
     * @return string
     */
    private function unreachable_error(axis $axis, float $target): string {
        return get_string('errorunreachable', 'qtype_timeline', $axis->reachable_hint($target));
    }

    /**
     * Whether a card can be reached from another through the arrows so far (cycle check).
     *
     * @param array $graph Adjacency lists.
     * @param int $from Start.
     * @param int $target Card to look for.
     * @return bool
     */
    private function reachable(array $graph, int $from, int $target): bool {
        $stack = [$from];
        $seen = [];
        while ($stack) {
            $node = array_pop($stack);
            if ($node === $target) {
                return true;
            }
            if (isset($seen[$node])) {
                continue;
            }
            $seen[$node] = true;
            foreach ($graph[$node] ?? [] as $next) {
                $stack[] = $next;
            }
        }
        return false;
    }

    /**
     * Example of a valid value for an axis type, used in error messages.
     *
     * @param string $type Axis type.
     * @return string
     */
    private function value_hint(string $type): string {
        return get_string('valuehint' . $type, 'qtype_timeline');
    }
}
