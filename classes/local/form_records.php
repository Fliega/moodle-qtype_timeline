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

/**
 * Turns form-shaped data (the editing form, XML import, the generator) into table rows.
 *
 * The rows carry no ids. Saving matches them to existing rows; a draft (the
 * "try it" view of the form) gives them made-up ids and never stores them.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class form_records {
    /** @var int First made-up id of the lanes of a draft. */
    private const DRAFT_LANE_IDS = 1000;

    /** @var int First made-up id of the cards of a draft. */
    private const DRAFT_NODE_IDS = 2000;

    /**
     * Constructor.
     *
     * @param string $mode Timeline mode.
     * @param \stdClass $options Option columns, without the combined feedback.
     * @param \stdClass[] $lanes Lanes by form row (1-based): label, colorhex, sortorder.
     * @param \stdClass[] $nodes Cards by form row (1-based), with lanerow and the raw editor values
     *     contentfield and feedbackfield.
     * @param \stdClass[] $edges Arrows: fromrow, torow, relationshiptype, weight, feedback.
     */
    public function __construct(
        /** @var string Timeline mode. */
        public readonly string $mode,
        /** @var \stdClass Option columns, without the combined feedback. */
        public readonly \stdClass $options,
        /** @var \stdClass[] Lanes by form row (1-based). */
        public readonly array $lanes,
        /** @var \stdClass[] Cards by form row (1-based). */
        public readonly array $nodes,
        /** @var \stdClass[] Arrows. */
        public readonly array $edges,
    ) {
    }

    /**
     * Reads form-shaped data.
     *
     * @param \stdClass $data Form data.
     * @return self
     */
    public static function from_form(\stdClass $data): self {
        global $CFG;
        require_once($CFG->dirroot . '/question/type/timeline/questiontype.php');

        $mode = mode::clean($data->timelinemode ?? null);
        $options = self::read_options($data, $mode);
        $axis = axis::from_options($options);
        $lanes = mode::has_lanes($mode) ? self::read_lanes($data) : [];
        $nodes = self::read_nodes($data, $axis, $lanes);
        $labels = json_decode((string)($options->relationtypes ?? ''), true) ?: [];
        $edges = mode::has_edges($mode) ? self::read_edges($data, $nodes, $labels) : [];
        return new self($mode, $options, $lanes, $nodes, $edges);
    }

    /**
     * Option columns.
     *
     * @param \stdClass $data Form data.
     * @param string $mode Timeline mode.
     * @return \stdClass
     */
    private static function read_options(\stdClass $data, string $mode): \stdClass {
        $options = new \stdClass();
        $options->timelinemode = $mode;
        $options->axistype = $mode === mode::CAUSAL ? axis::TYPE_NONE
            : (in_array($data->axistype ?? '', \qtype_timeline::AXIS_TYPES, true) ? $data->axistype : axis::TYPE_NUMERIC);
        foreach (['axismin', 'axismax', 'axisunit', 'tickinterval', 'minortickinterval'] as $field) {
            $value = \core_text::substr(trim((string)($data->$field ?? '')), 0, 30);
            $options->$field = ($value === '' || $mode === mode::CAUSAL) ? null : $value;
        }
        $options->snaptoticks = empty($data->snaptoticks) ? 0 : 1;
        $options->orientation = $mode === mode::CAUSAL ? orientation::HORIZONTAL : orientation::clean($data->orientation ?? null);
        $options->shufflecards = empty($data->shufflecards) ? 0 : 1;
        if ($mode === mode::HYBRID) {
            $percent = max(0.0, min(100.0, (float)str_replace(',', '.', (string)($data->axisweightpercent ?? 50))));
            $options->axisweight = round($percent / 100, 5);
            $options->causalweight = round(1 - $percent / 100, 5);
        } else if ($mode === mode::CAUSAL) {
            [$options->axisweight, $options->causalweight] = [0, 1];
        } else {
            [$options->axisweight, $options->causalweight] = [1, 0];
        }
        $labels = mode::has_edges($mode) ? \qtype_timeline::clean_labels($data->relationtypes ?? '') : [];
        $options->relationtypes = $labels ? json_encode($labels) : null;
        $rules = [];
        foreach (\qtype_timeline::GRADING_FIELDS as $field) {
            if (isset($data->$field) && $data->$field !== '') {
                $rules[$field] = str_replace(',', '.', (string)$data->$field);
            }
        }
        if (isset($rules['falloff']) && $options->axistype === axis::TYPE_DATETIME) {
            // The falloff of a date and time axis is entered with a unit and stored in minutes.
            $rules['falloff'] = axis::parse_interval(axis::TYPE_DATETIME, $rules['falloff']) ?? 0;
        }
        $options->gradingconfig = grading_config::from_array($rules)->to_json();
        return $options;
    }

    /**
     * Lanes with a label.
     *
     * @param \stdClass $data Form data.
     * @return \stdClass[]
     */
    private static function read_lanes(\stdClass $data): array {
        $lanes = [];
        foreach (($data->lanelabel ?? []) as $row => $label) {
            $label = \core_text::substr(trim(plain_text::clean((string)$label)), 0, 255);
            if ($label === '' || count($lanes) >= \qtype_timeline::MAX_LANES_LIMIT) {
                continue;
            }
            $color = strtolower(trim((string)($data->lanecolor[$row] ?? '')));
            // Form rows are 0-based, lane selects use 1-based row numbers.
            $lanes[(int)$row + 1] = (object)[
                'label' => $label,
                'colorhex' => preg_match('/^#[0-9a-f]{6}$/', $color) ? $color : null,
                'sortorder' => count($lanes) + 1,
            ];
        }
        return $lanes;
    }

    /**
     * Cards with a title.
     *
     * @param \stdClass $data Form data.
     * @param axis $axis Axis.
     * @param array $lanes Lanes by form row.
     * @return \stdClass[]
     */
    private static function read_nodes(\stdClass $data, axis $axis, array $lanes): array {
        $nodes = [];
        foreach (($data->nodetitle ?? []) as $row => $title) {
            $title = \core_text::substr(trim(plain_text::clean((string)$title)), 0, 255);
            if ($title === '' || count($nodes) >= \qtype_timeline::MAX_CARDS_LIMIT) {
                continue;
            }
            $node = (object)['sortorder' => count($nodes) + 1, 'title' => $title];
            $node->isdistractor = empty($data->nodedistractor[$row]) ? 0 : 1;
            $target = $axis->has_axis() && !$node->isdistractor
                ? axis::parse_value($axis->type, (string)($data->nodetarget[$row] ?? '')) : null;
            $node->targetpos = $target;
            $tolerance = axis::parse_interval($axis->type, (string)($data->nodetolerance[$row] ?? ''));
            $node->tolerance = $node->isdistractor ? 0 : ($tolerance ?? 0);
            $end = $target === null ? null : axis::parse_value($axis->type, (string)($data->nodetargetend[$row] ?? ''));
            $node->targetend = $end !== null && $end > $target ? $end : null;
            $endtolerance = axis::parse_interval($axis->type, (string)($data->nodeendtolerance[$row] ?? ''));
            $node->endtolerance = $node->targetend === null ? 0 : ($endtolerance ?? 0);
            $lanerow = (int)($data->nodelane[$row] ?? 0);
            $node->lanerow = (!$node->isdistractor && isset($lanes[$lanerow])) ? $lanerow : null;
            $weight = axis::parse_interval(axis::TYPE_NUMERIC, (string)($data->nodeweight[$row] ?? '1'));
            $node->weight = $weight ?? 1;
            foreach (['layoutx', 'layouty'] as $field) {
                $raw = (string)($data->{'node' . $field}[$row] ?? '');
                $node->$field = is_numeric($raw) ? round(max(0, min(1, (float)$raw)), 5) : null;
            }
            $node->contentfield = $data->nodecontent[$row] ?? '';
            $node->feedbackfield = $data->nodefeedback[$row] ?? '';
            $node->cardkey = $data->nodekey[$row] ?? '';
            $nodes[(int)$row + 1] = $node;
        }
        // Cards keep the key they came with; new and copied cards get a fresh one.
        $keys = card_keys::assign(array_map(fn($node) => $node->cardkey, $nodes));
        foreach ($nodes as $row => $node) {
            $node->cardkey = $keys[$row];
        }
        return $nodes;
    }

    /**
     * Arrows between existing cards, without loops to the same card and without duplicates.
     *
     * @param \stdClass $data Form data.
     * @param array $nodes Cards by form row.
     * @param string[] $labels Relationship labels.
     * @return \stdClass[]
     */
    private static function read_edges(\stdClass $data, array $nodes, array $labels): array {
        $edges = [];
        foreach (($data->edgefrom ?? []) as $row => $from) {
            $from = (int)$from;
            $to = (int)($data->edgeto[$row] ?? 0);
            if (!isset($nodes[$from]) || !isset($nodes[$to]) || $from === $to || isset($edges["{$from}>{$to}"])) {
                continue;
            }
            $label = trim(plain_text::clean((string)($data->edgelabel[$row] ?? '')));
            $weight = axis::parse_interval(axis::TYPE_NUMERIC, (string)($data->edgeweight[$row] ?? '1'));
            $edges["{$from}>{$to}"] = (object)[
                'fromrow' => $from,
                'torow' => $to,
                'relationshiptype' => in_array($label, $labels, true) ? $label : null,
                'weight' => $weight ?? 1,
                'feedback' => \core_text::substr(trim(plain_text::clean((string)($data->edgefeedback[$row] ?? ''))), 0, 1000)
                    ?: null,
            ];
        }
        return array_values($edges);
    }

    /**
     * Options with lanes, cards and arrows as get_question_options() returns them, with made-up ids.
     *
     * Card bodies and feedback keep their draft file links; nothing is stored.
     *
     * @return \stdClass
     */
    public function to_draft_options(): \stdClass {
        $options = clone $this->options;
        foreach (['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'] as $field) {
            $options->$field = '';
            $options->{$field . 'format'} = FORMAT_HTML;
        }
        $options->shownumcorrect = 0;
        $options->lanes = [];
        foreach ($this->lanes as $row => $lane) {
            $id = self::DRAFT_LANE_IDS + $row;
            $options->lanes[$id] = (object)['id' => $id, 'label' => $lane->label, 'colorhex' => $lane->colorhex,
                'sortorder' => $lane->sortorder];
        }
        $options->nodes = [];
        foreach ($this->nodes as $row => $node) {
            $id = self::DRAFT_NODE_IDS + $row;
            $record = clone $node;
            $record->id = $id;
            $record->laneid = $node->lanerow ? self::DRAFT_LANE_IDS + $node->lanerow : null;
            [$record->content, $record->contentformat] = self::editor_text($node->contentfield);
            [$record->feedback, $record->feedbackformat] = self::editor_text($node->feedbackfield);
            unset($record->lanerow, $record->contentfield, $record->feedbackfield);
            $options->nodes[$id] = $record;
        }
        $options->edges = [];
        foreach ($this->edges as $index => $edge) {
            $options->edges[$index + 1] = (object)[
                'id' => $index + 1,
                'fromnodeid' => self::DRAFT_NODE_IDS + $edge->fromrow,
                'tonodeid' => self::DRAFT_NODE_IDS + $edge->torow,
                'relationshiptype' => $edge->relationshiptype,
                'weight' => $edge->weight,
                'feedback' => $edge->feedback,
            ];
        }
        return $options;
    }

    /**
     * Text and format of an editor value.
     *
     * @param array|string $field Editor value or plain text.
     * @return array [text, format]
     */
    private static function editor_text(array|string $field): array {
        if (!is_array($field)) {
            return [trim($field), FORMAT_HTML];
        }
        return [trim((string)($field['text'] ?? '')), (int)($field['format'] ?? FORMAT_HTML)];
    }
}
