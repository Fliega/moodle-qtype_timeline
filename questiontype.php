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
 * Question type class for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use qtype_timeline\grading\response_classes;
use qtype_timeline\local\axis;
use qtype_timeline\local\card;
use qtype_timeline\local\card_keys;
use qtype_timeline\local\form_records;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\link;
use qtype_timeline\local\mode;
use qtype_timeline\local\numbering;
use qtype_timeline\local\orientation;
use qtype_timeline\local\plain_text;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/questiontypebase.php');
require_once($CFG->dirroot . '/question/type/timeline/question.php');

/**
 * The timeline question type: storage, loading, deletion, import and export.
 *
 * Form data and imported data share one shape (parallel arrays per card,
 * lane and arrow), so {@see self::save_question_options()} has a single
 * code path for the editing form, XML import and the test generator.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline extends question_type {
    /** @var int Hard upper limit of cards per question. */
    public const MAX_CARDS_LIMIT = 100;

    /** @var int Hard upper limit of swimlanes per question. */
    public const MAX_LANES_LIMIT = 12;

    /** @var int Hard upper limit of relationship labels. */
    public const MAX_LABELS = 20;

    /** @var string[] Grading rule fields on the form, stored in the gradingconfig JSON. */
    public const GRADING_FIELDS = ['falloff', 'lanemultiplier', 'orderfallback', 'ordercredit',
        'labelmultiplier', 'transitive', 'transitivecredit', 'distractorpenalty', 'intervalscoring', 'axisscoring',
        'graphscoring'];

    /** @var string[] Card fields in Moodle XML, each read from and written to the form field "node" + name. */
    public const XML_CARD_FIELDS = ['key', 'distractor', 'target', 'tolerance', 'targetend', 'endtolerance', 'lane', 'weight',
        'layoutx', 'layouty'];

    /** @var string[] Axis types an author can choose. */
    public const AXIS_TYPES = [axis::TYPE_DATE, axis::TYPE_DATETIME, axis::TYPE_NUMERIC, axis::TYPE_STEPS];

    /** @var string[] Option fields stored as plain columns. */
    public const OPTION_FIELDS = ['timelinemode', 'axistype', 'axismin', 'axismax', 'axisunit',
        'tickinterval', 'minortickinterval', 'snaptoticks', 'orientation', 'shufflecards'];

    /**
     * Configured maximum number of cards.
     *
     * @return int
     */
    public static function max_cards(): int {
        $value = (int)get_config('qtype_timeline', 'maxcards');
        return $value > 1 ? min($value, self::MAX_CARDS_LIMIT) : 40;
    }

    /**
     * Configured maximum number of lanes.
     *
     * @return int
     */
    public static function max_lanes(): int {
        $value = (int)get_config('qtype_timeline', 'maxlanes');
        return $value > 1 ? min($value, self::MAX_LANES_LIMIT) : 8;
    }

    #[\Override]
    public function is_usable_by_random() {
        return true;
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return 0;
    }

    #[\Override]
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        foreach (['timelinemode', 'axistype', 'orientation', 'snaptoticks', 'shufflecards'] as $name) {
            if (isset($fromform->$name)) {
                $this->set_default_value($name, (string)$fromform->$name);
            }
        }
    }

    /**
     * Splits the relationship label text area (one label per line) into a clean list.
     *
     * @param string|array|null $raw Text or list.
     * @return string[]
     */
    public static function clean_labels(string|array|null $raw): array {
        $lines = is_array($raw) ? $raw : preg_split('/\R/', (string)$raw);
        $labels = [];
        foreach ($lines as $line) {
            $line = core_text::substr(trim(plain_text::clean((string)$line)), 0, 255);
            if ($line !== '' && !in_array($line, $labels, true)) {
                $labels[] = $line;
            }
        }
        return array_slice($labels, 0, self::MAX_LABELS);
    }

    #[\Override]
    public function save_question_options($question) {
        global $DB;

        $context = $question->context;
        $records = form_records::from_form($question);
        $transaction = $DB->start_delegated_transaction();

        // Options row.
        $options = $DB->get_record('qtype_timeline_options', ['questionid' => $question->id]);
        if (!$options) {
            $options = (object)['questionid' => $question->id];
            // Placeholder values for NOT NULL text columns; the helper below fills them.
            $options->correctfeedback = '';
            $options->partiallycorrectfeedback = '';
            $options->incorrectfeedback = '';
            $options->id = $DB->insert_record('qtype_timeline_options', $options);
        }
        foreach ((array)$records->options as $field => $value) {
            $options->$field = $value;
        }
        $options = $this->save_combined_feedback_helper($options, $question, $context, true);
        $DB->update_record('qtype_timeline_options', $options);

        $laneids = $this->save_lanes((int)$question->id, $records->lanes);
        $nodeids = $this->save_nodes((int)$question->id, $context->id, $records->nodes, $laneids);

        // Arrows are simple rows without files: replace them.
        $DB->delete_records('qtype_timeline_edges', ['questionid' => $question->id]);
        foreach ($records->edges as $edge) {
            $DB->insert_record('qtype_timeline_edges', (object)[
                'questionid' => $question->id,
                'fromnodeid' => $nodeids[$edge->fromrow],
                'tonodeid' => $nodeids[$edge->torow],
                'relationshiptype' => $edge->relationshiptype,
                'weight' => $edge->weight,
                'feedback' => $edge->feedback,
            ]);
        }

        $this->save_hints($question, true);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Saves the lanes, reusing existing rows by position so ids stay stable.
     *
     * @param int $questionid Question id.
     * @param array $lanes Lanes by form row, from {@see form_records}.
     * @return int[] Lane ids by form row.
     */
    protected function save_lanes(int $questionid, array $lanes): array {
        global $DB;
        $oldlanes = array_values($DB->get_records('qtype_timeline_lanes', ['questionid' => $questionid], 'sortorder, id'));
        $laneids = [];
        foreach ($lanes as $row => $lane) {
            $record = array_shift($oldlanes) ?: (object)['questionid' => $questionid];
            $record->label = $lane->label;
            $record->colorhex = $lane->colorhex;
            $record->sortorder = $lane->sortorder;
            if (empty($record->id)) {
                $record->id = $DB->insert_record('qtype_timeline_lanes', $record);
            } else {
                $DB->update_record('qtype_timeline_lanes', $record);
            }
            $laneids[$row] = (int)$record->id;
        }
        foreach ($oldlanes as $oldlane) {
            $DB->delete_records('qtype_timeline_lanes', ['id' => $oldlane->id]);
        }
        return $laneids;
    }

    /**
     * Saves the cards with their files, reusing existing rows by position.
     *
     * @param int $questionid Question id.
     * @param int $contextid Question context id.
     * @param array $nodes Cards by form row, from {@see form_records}.
     * @param int[] $laneids Lane ids by form row.
     * @return int[] Card ids by form row.
     */
    protected function save_nodes(int $questionid, int $contextid, array $nodes, array $laneids): array {
        global $DB;
        $oldnodes = array_values($DB->get_records('qtype_timeline_nodes', ['questionid' => $questionid], 'sortorder, id'));
        $nodeids = [];
        foreach ($nodes as $row => $values) {
            $node = array_shift($oldnodes)
                ?: (object)['questionid' => $questionid, 'title' => $values->title, 'cardkey' => $values->cardkey];
            if (empty($node->id)) {
                $node->id = $DB->insert_record('qtype_timeline_nodes', $node);
            }
            foreach ((array)$values as $field => $value) {
                if (!in_array($field, ['lanerow', 'contentfield', 'feedbackfield'], true)) {
                    $node->$field = $value;
                }
            }
            $node->laneid = $values->lanerow ? ($laneids[$values->lanerow] ?? null) : null;
            $node->content = $this->save_editor_field(
                $values->contentfield,
                $contextid,
                'nodecontent',
                (int)$node->id,
                $node->contentformat
            );
            $node->feedback = $this->save_editor_field(
                $values->feedbackfield,
                $contextid,
                'nodefeedback',
                (int)$node->id,
                $node->feedbackformat
            );
            $DB->update_record('qtype_timeline_nodes', $node);
            $nodeids[$row] = (int)$node->id;
        }
        $fs = get_file_storage();
        foreach ($oldnodes as $oldnode) {
            $fs->delete_area_files($contextid, 'qtype_timeline', 'nodecontent', $oldnode->id);
            $fs->delete_area_files($contextid, 'qtype_timeline', 'nodefeedback', $oldnode->id);
            $DB->delete_records('qtype_timeline_nodes', ['id' => $oldnode->id]);
        }
        return $nodeids;
    }

    /**
     * Saves an editor field (text plus draft files) of a card.
     *
     * @param array|string $field Editor value: ['text' => ..., 'format' => ..., 'itemid' => ...] or plain text.
     * @param int $contextid Question context id.
     * @param string $filearea File area.
     * @param int $nodeid Node id (file item id).
     * @param mixed $format Set to the text format (by reference).
     * @return string|null Text with rewritten file URLs, null when empty.
     */
    protected function save_editor_field(
        array|string $field,
        int $contextid,
        string $filearea,
        int $nodeid,
        &$format
    ): ?string {
        if (!is_array($field)) {
            $field = ['text' => (string)$field, 'format' => FORMAT_HTML];
        }
        $format = (int)($field['format'] ?? FORMAT_HTML);
        $text = trim((string)($field['text'] ?? ''));
        if (!empty($field['itemid'])) {
            $text = file_save_draft_area_files(
                (int)$field['itemid'],
                $contextid,
                'qtype_timeline',
                $filearea,
                $nodeid,
                $this->fileoptions,
                $text
            );
        } else {
            get_file_storage()->delete_area_files($contextid, 'qtype_timeline', $filearea, $nodeid);
        }
        // Editors leave markup such as <p></p> behind; treat text-free bodies without media as empty.
        $hasmedia = (bool)preg_match('/<(img|audio|video|object|iframe|svg|math)\\b/i', $text);
        return (!$hasmedia && trim(html_to_text($text, 0, false)) === '') ? null : $text;
    }

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);

        $options = $DB->get_record('qtype_timeline_options', ['questionid' => $question->id]);
        if (!$options) {
            // Data from an incompatible earlier build (or a damaged import): render a notice, not an error.
            $question->options = (object)[
                'incompatible' => true,
                'timelinemode' => mode::SCALE,
                'axistype' => axis::TYPE_NUMERIC,
                'lanes' => [],
                'nodes' => [],
                'edges' => [],
                'correctfeedback' => '',
                'correctfeedbackformat' => FORMAT_HTML,
                'partiallycorrectfeedback' => '',
                'partiallycorrectfeedbackformat' => FORMAT_HTML,
                'incorrectfeedback' => '',
                'incorrectfeedbackformat' => FORMAT_HTML,
                'shownumcorrect' => 0,
            ];
            return true;
        }
        $question->options = $options;
        $question->options->lanes = $DB->get_records('qtype_timeline_lanes', ['questionid' => $question->id], 'sortorder, id');
        $question->options->nodes = $DB->get_records('qtype_timeline_nodes', ['questionid' => $question->id], 'sortorder, id');
        $question->options->edges = $DB->get_records('qtype_timeline_edges', ['questionid' => $question->id], 'id');
        numbering::apply($question->options);
        return true;
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $options = $questiondata->options;
        $question->incompatible = !empty($options->incompatible);
        $question->timelinemode = mode::clean($options->timelinemode ?? null);
        $question->axis = axis::from_options($options);
        $question->orientation = orientation::clean($options->orientation ?? null);
        $question->gradingconfig = grading_config::from_json($options->gradingconfig ?? null);
        $question->axisweight = (float)($options->axisweight ?? 1);
        $question->causalweight = (float)($options->causalweight ?? 0);
        $question->shufflecards = !empty($options->shufflecards ?? 1);
        $labels = json_decode((string)($options->relationtypes ?? ''), true);
        $question->relationtypes = is_array($labels) ? self::clean_labels($labels) : [];

        $lanenumbers = [];
        $question->lanes = [];
        foreach ($options->lanes ?? [] as $lane) {
            $number = count($question->lanes) + 1;
            $lanenumbers[(int)$lane->id] = $number;
            $question->lanes[$number] = (object)[
                'id' => (int)$lane->id,
                'label' => (string)$lane->label,
                'colorhex' => (string)($lane->colorhex ?? ''),
            ];
        }
        $question->cards = [];
        $nodenumbers = [];
        foreach ($options->nodes ?? [] as $node) {
            $card = card::from_record($node, $lanenumbers);
            // Renumber defensively so card numbers are always 1..n.
            $number = count($question->cards) + 1;
            if ($card->number !== $number) {
                $node = clone $node;
                $node->sortorder = $number;
                $card = card::from_record($node, $lanenumbers);
            }
            $question->cards[$number] = $card;
            $nodenumbers[(int)$node->id] = $number;
        }
        $question->links = [];
        foreach ($options->edges ?? [] as $edge) {
            $from = $nodenumbers[(int)$edge->fromnodeid] ?? null;
            $to = $nodenumbers[(int)$edge->tonodeid] ?? null;
            if ($from && $to) {
                $question->links[] = new link(
                    $from,
                    $to,
                    (string)($edge->relationshiptype ?? ''),
                    max(0.0, (float)($edge->weight ?? 1)),
                    (string)($edge->feedback ?? '')
                );
            }
        }
        $this->initialise_combined_feedback($question, $questiondata, true);
    }

    #[\Override]
    protected function make_hint($hint) {
        return question_hint_with_parts::load_from_record($hint);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        // The parent removes the files first and needs the cards for that.
        parent::delete_question($questionid, $contextid);
        $DB->delete_records('qtype_timeline_edges', ['questionid' => $questionid]);
        $DB->delete_records('qtype_timeline_nodes', ['questionid' => $questionid]);
        $DB->delete_records('qtype_timeline_lanes', ['questionid' => $questionid]);
        $DB->delete_records('qtype_timeline_options', ['questionid' => $questionid]);
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        global $DB;
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
        $this->delete_files_in_combined_feedback($questionid, $contextid);
        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select('qtype_timeline_nodes', 'id', 'questionid = ?', [$questionid]) as $nodeid) {
            $fs->delete_area_files($contextid, 'qtype_timeline', 'nodecontent', $nodeid);
            $fs->delete_area_files($contextid, 'qtype_timeline', 'nodefeedback', $nodeid);
        }
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        global $DB;
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_combined_feedback($questionid, $oldcontextid, $newcontextid);
        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select('qtype_timeline_nodes', 'id', 'questionid = ?', [$questionid]) as $nodeid) {
            $fs->move_area_files_to_new_context($oldcontextid, $newcontextid, 'qtype_timeline', 'nodecontent', $nodeid);
            $fs->move_area_files_to_new_context($oldcontextid, $newcontextid, 'qtype_timeline', 'nodefeedback', $nodeid);
        }
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        $question = $this->make_question($questiondata);
        $hasaxis = mode::has_axis($question->timelinemode);
        $parts = [];
        foreach ($question->cards as $number => $card) {
            $parts[$number] = [];
            foreach (response_classes::card_classes($card, $hasaxis) as $class => $fraction) {
                $parts[$number][$class] = new question_possible_response(
                    plain_text::format($card->title) . ': ' . get_string('class' . $class, 'qtype_timeline'),
                    $fraction
                );
            }
        }
        if (mode::has_edges($question->timelinemode)) {
            foreach (array_values($question->links) as $index => $link) {
                $arrow = $question->describe_edge($link->from, $link->to, $link->label);
                $part = response_classes::arrow_part($index);
                foreach (response_classes::arrow_classes() as $class => $fraction) {
                    $parts[$part][$class] = new question_possible_response(
                        $arrow . ': ' . get_string('classarrow' . $class, 'qtype_timeline'),
                        $fraction
                    );
                }
            }
            foreach (response_classes::extra_classes() as $class => $fraction) {
                $parts[response_classes::EXTRA_PART][$class] = new question_possible_response(
                    get_string('classextra' . $class, 'qtype_timeline'),
                    $fraction
                );
            }
        }
        return $parts;
    }

    /**
     * Converts stored question data into the parallel arrays used by the form and by import.
     *
     * @param stdClass $questiondata Question data with options loaded.
     * @return stdClass Object with nodetitle[], nodecontent[], lanelabel[], edgefrom[] ... fields.
     */
    public function options_to_form_arrays(stdClass $questiondata): stdClass {
        $options = $questiondata->options;
        $axis = axis::from_options($options);
        $data = new stdClass();
        $lanerows = [];
        foreach (array_values($options->lanes ?? []) as $row => $lane) {
            $data->lanelabel[$row] = $lane->label;
            $data->lanecolor[$row] = (string)($lane->colorhex ?? '');
            $lanerows[(int)$lane->id] = $row + 1;
        }
        $noderows = [];
        foreach (array_values($options->nodes ?? []) as $row => $node) {
            $data->nodetitle[$row] = $node->title;
            $data->nodecontent[$row] = ['text' => (string)($node->content ?? ''), 'format' => (int)$node->contentformat];
            $data->nodedistractor[$row] = (int)$node->isdistractor;
            $data->nodetarget[$row] = ($node->targetpos !== null && $node->targetpos !== '')
                ? $axis->format_input((float)$node->targetpos) : '';
            $data->nodetolerance[$row] = $axis->format_distance_input((float)$node->tolerance);
            $end = $node->targetend ?? null;
            $data->nodetargetend[$row] = ($end !== null && $end !== '') ? $axis->format_input((float)$end) : '';
            $data->nodeendtolerance[$row] = $data->nodetargetend[$row] === ''
                ? '' : $axis->format_distance_input((float)($node->endtolerance ?? 0));
            $data->nodelane[$row] = $node->laneid ? ($lanerows[(int)$node->laneid] ?? 0) : 0;
            $data->nodeweight[$row] = axis::format_number((float)$node->weight, 7);
            $data->nodelayoutx[$row] = $node->layoutx === null || $node->layoutx === '' ? ''
                : axis::format_number((float)$node->layoutx, 5);
            $data->nodelayouty[$row] = $node->layouty === null || $node->layouty === '' ? ''
                : axis::format_number((float)$node->layouty, 5);
            $data->nodefeedback[$row] = ['text' => (string)($node->feedback ?? ''), 'format' => (int)$node->feedbackformat];
            $data->nodekey[$row] = card_keys::clean($node->cardkey ?? '') ?: (string)($row + 1);
            $data->nodeid[$row] = (int)$node->id;
            $noderows[(int)$node->id] = $row + 1;
        }
        foreach (array_values($options->edges ?? []) as $row => $edge) {
            $data->edgefrom[$row] = $noderows[(int)$edge->fromnodeid] ?? 0;
            $data->edgeto[$row] = $noderows[(int)$edge->tonodeid] ?? 0;
            $data->edgelabel[$row] = (string)($edge->relationshiptype ?? '');
            $data->edgeweight[$row] = axis::format_number((float)$edge->weight, 7);
            $data->edgefeedback[$row] = (string)($edge->feedback ?? '');
        }
        $labels = json_decode((string)($options->relationtypes ?? ''), true);
        $data->relationtypes = is_array($labels) ? implode("\n", $labels) : '';
        $rules = grading_config::from_json($options->gradingconfig ?? null)->to_array();
        foreach ($rules as $key => $value) {
            if (is_string($value)) {
                $data->$key = $value;
            } else {
                $data->$key = is_bool($value) ? (int)$value : axis::format_number((float)$value, 6);
            }
        }
        if ($axis->type === axis::TYPE_DATETIME) {
            $data->falloff = $axis->format_distance_input((float)$rules['falloff']);
        }
        $data->axisweightpercent = axis::format_number(100 * (float)($options->axisweight ?? 0.5), 2);
        return $data;
    }

    #[\Override]
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $options = $question->options;
        if (!empty($options->incompatible)) {
            return '';
        }
        $contextid = $question->contextid;
        $fs = get_file_storage();
        $form = $this->options_to_form_arrays($question);
        $out = '';
        foreach (self::OPTION_FIELDS as $field) {
            $out .= "    <{$field}>" . $format->xml_escape((string)($options->$field ?? '')) . "</{$field}>\n";
        }
        $out .= '    <axisweight>' . (float)$options->axisweight . "</axisweight>\n";
        $out .= '    <causalweight>' . (float)$options->causalweight . "</causalweight>\n";
        foreach (self::clean_labels($form->relationtypes) as $label) {
            $out .= '    <relationtype>' . $format->xml_escape($label) . "</relationtype>\n";
        }
        $out .= '    <gradingconfig>' . $format->xml_escape((string)$options->gradingconfig) . "</gradingconfig>\n";
        foreach ($form->lanelabel ?? [] as $row => $label) {
            $out .= "    <lane>\n      <label>" . $format->xml_escape($label) . "</label>\n";
            $out .= '      <colorhex>' . $format->xml_escape($form->lanecolor[$row]) . "</colorhex>\n    </lane>\n";
        }
        foreach ($form->nodetitle ?? [] as $row => $title) {
            $nodeid = $form->nodeid[$row];
            $out .= "    <card>\n";
            $out .= '      <title>' . $format->xml_escape($title) . "</title>\n";
            $out .= '      <content ' . $format->format($form->nodecontent[$row]['format']) . ">\n";
            $out .= $format->writetext($form->nodecontent[$row]['text'], 4);
            $out .= $format->write_files($fs->get_area_files($contextid, 'qtype_timeline', 'nodecontent', $nodeid));
            $out .= "      </content>\n";
            foreach (self::XML_CARD_FIELDS as $field) {
                $out .= "      <{$field}>" . $format->xml_escape((string)$form->{'node' . $field}[$row]) . "</{$field}>\n";
            }
            $out .= '      <feedback ' . $format->format($form->nodefeedback[$row]['format']) . ">\n";
            $out .= $format->writetext($form->nodefeedback[$row]['text'], 4);
            $out .= $format->write_files($fs->get_area_files($contextid, 'qtype_timeline', 'nodefeedback', $nodeid));
            $out .= "      </feedback>\n    </card>\n";
        }
        foreach ($form->edgefrom ?? [] as $row => $from) {
            $out .= "    <edge>\n      <from>{$from}</from>\n      <to>{$form->edgeto[$row]}</to>\n";
            $out .= '      <label>' . $format->xml_escape($form->edgelabel[$row]) . "</label>\n";
            $out .= '      <weight>' . $form->edgeweight[$row] . "</weight>\n";
            $out .= '      <feedback>' . $format->xml_escape($form->edgefeedback[$row]) . "</feedback>\n    </edge>\n";
        }
        $out .= $format->write_combined_feedback($options, $question->id, $contextid);
        return $out;
    }

    /**
     * Tells the author during an import which cards cannot reach their target because of snapping.
     *
     * The message is printed here because the import stops at the first question whose save returns a notice.
     *
     * @param stdClass $question Imported question in the shape of the form data.
     */
    private function warn_about_unreachable_cards(stdClass $question): void {
        global $OUTPUT;
        $axis = axis::from_options($question);
        $titles = [];
        foreach ($question->nodetitle ?? [] as $row => $title) {
            if (!empty($question->nodedistractor[$row])) {
                continue;
            }
            $target = axis::parse_value($axis->type, (string)$question->nodetarget[$row]);
            $tolerance = axis::parse_interval($axis->type, (string)$question->nodetolerance[$row]) ?? 0.0;
            $end = axis::parse_value($axis->type, (string)($question->nodetargetend[$row] ?? ''));
            $endtolerance = axis::parse_interval($axis->type, (string)($question->nodeendtolerance[$row] ?? '')) ?? 0.0;
            if (
                ($target !== null && !$axis->is_reachable($target, $tolerance))
                || ($target !== null && $end !== null && !$axis->is_reachable($end, $endtolerance))
            ) {
                $titles[] = s($title);
            }
        }
        if ($titles) {
            echo $OUTPUT->notification(get_string('importunreachable', 'qtype_timeline', [
                'question' => s($question->name),
                'cards' => implode(', ', $titles),
            ]), 'warning');
        }
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (!isset($data['@']['type']) || $data['@']['type'] !== 'timeline') {
            return false;
        }
        $qo = $format->import_headers($data);
        $qo->qtype = 'timeline';
        foreach (self::OPTION_FIELDS as $field) {
            $qo->$field = $format->getpath($data, ['#', $field, 0, '#'], '');
        }
        $axisweight = (float)$format->getpath($data, ['#', 'axisweight', 0, '#'], 1);
        $causalweight = (float)$format->getpath($data, ['#', 'causalweight', 0, '#'], 0);
        $total = $axisweight + $causalweight;
        $qo->axisweightpercent = $total > 0 ? round(100 * $axisweight / $total, 2) : 50;
        $labels = [];
        foreach ($format->getpath($data, ['#', 'relationtype'], []) as $label) {
            $labels[] = $format->getpath($label, ['#'], '');
        }
        $qo->relationtypes = implode("\n", $labels);
        $rules = grading_config::from_json($format->getpath($data, ['#', 'gradingconfig', 0, '#'], ''))->to_array();
        foreach ($rules as $key => $value) {
            $qo->$key = is_bool($value) ? (int)$value : $value;
        }
        foreach ($format->getpath($data, ['#', 'lane'], []) as $row => $lane) {
            $qo->lanelabel[$row] = $format->getpath($lane, ['#', 'label', 0, '#'], '');
            $qo->lanecolor[$row] = $format->getpath($lane, ['#', 'colorhex', 0, '#'], '');
        }
        foreach ($format->getpath($data, ['#', 'card'], []) as $row => $card) {
            $qo->nodetitle[$row] = $format->getpath($card, ['#', 'title', 0, '#'], '');
            $qo->nodecontent[$row] = $format->import_text_with_files($card, ['#', 'content', 0], '', 'html');
            // Files from 1.1 and earlier have no card ends: those cards mark single points.
            foreach (self::XML_CARD_FIELDS as $field) {
                $qo->{'node' . $field}[$row] = $format->getpath($card, ['#', $field, 0, '#'], '');
            }
            $qo->nodefeedback[$row] = $format->import_text_with_files($card, ['#', 'feedback', 0], '', 'html');
        }
        foreach ($format->getpath($data, ['#', 'edge'], []) as $row => $edge) {
            $qo->edgefrom[$row] = (int)$format->getpath($edge, ['#', 'from', 0, '#'], 0);
            $qo->edgeto[$row] = (int)$format->getpath($edge, ['#', 'to', 0, '#'], 0);
            $qo->edgelabel[$row] = $format->getpath($edge, ['#', 'label', 0, '#'], '');
            $qo->edgeweight[$row] = $format->getpath($edge, ['#', 'weight', 0, '#'], '1');
            $qo->edgefeedback[$row] = $format->getpath($edge, ['#', 'feedback', 0, '#'], '');
        }
        $this->warn_about_unreachable_cards($qo);
        $format->import_combined_feedback($qo, $data, true);
        $format->import_hints($qo, $data, true, true, $format->get_format($qo->questiontextformat));
        return $qo;
    }
}
