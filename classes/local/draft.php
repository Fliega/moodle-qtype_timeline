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
 * A question as it stands on the editing form, before it is saved.
 *
 * The visual editor sends the form fields as JSON. A draft turns them into a
 * question object that can be checked and graded; nothing is stored.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class draft {
    /** @var string[] Fields read from the form. */
    private const FIELDS = ['timelinemode', 'axistype', 'axismin', 'axismax', 'axisunit', 'tickinterval', 'minortickinterval',
        'snaptoticks', 'orientation', 'axisweightpercent', 'relationtypes', 'falloff', 'lanemultiplier', 'orderfallback',
        'ordercredit', 'labelmultiplier', 'transitive', 'transitivecredit', 'distractorpenalty', 'intervalscoring',
        'axisscoring', 'graphscoring', 'lanelabel', 'lanecolor', 'nodetitle', 'nodedistractor', 'nodetarget',
        'nodetolerance', 'nodetargetend', 'nodeendtolerance', 'nodelane', 'nodeweight', 'nodelayoutx',
        'nodelayouty', 'nodefeedback', 'edgefrom', 'edgeto', 'edgelabel', 'edgeweight', 'edgefeedback'];

    /** @var int Most fields read. */
    private const MAX_FIELDS = 3000;

    /** @var int Most characters of one field. */
    private const MAX_VALUE = 20000;

    /** @var string[] Capabilities that let a user try a question on the editing form. */
    public const CAPABILITIES = ['moodle/question:add', 'moodle/question:editall', 'moodle/question:editmine'];

    /**
     * Constructor.
     *
     * @param form_records $records Rows made from the form.
     */
    public function __construct(
        /** @var form_records Rows made from the form. */
        public readonly form_records $records,
    ) {
    }

    /**
     * Reads the form fields sent by the visual editor.
     *
     * @param string $json Object of field name (such as "nodetitle[2]") and value.
     * @return self
     * @throws \invalid_parameter_exception When the data is not such an object.
     */
    public static function from_json(string $json): self {
        $flat = json_decode($json, true);
        if (!is_array($flat) || count($flat) > self::MAX_FIELDS) {
            throw new \invalid_parameter_exception('The form data is not valid.');
        }
        $data = [];
        foreach ($flat as $name => $value) {
            if (
                !is_string($value) || !preg_match('/^([a-z]+)(?:\[(\d{1,3})\](\[text\])?)?$/', (string)$name, $match)
                    || !in_array($match[1], self::FIELDS, true)
            ) {
                continue;
            }
            $value = \core_text::substr($value, 0, self::MAX_VALUE);
            $field = $match[1];
            if (($match[2] ?? '') === '') {
                $data[$field] = $value;
            } else if (($match[3] ?? '') === '') {
                $data[$field][(int)$match[2]] = $value;
            } else {
                $data[$field][(int)$match[2]] = ['text' => $value, 'format' => FORMAT_HTML];
            }
        }
        return new self(form_records::from_form((object)$data));
    }

    /**
     * Throws an exception unless the user may add or edit questions in a context.
     *
     * @param \context $context Context of the question bank.
     * @throws \required_capability_exception
     */
    public static function require_can_author(\context $context): void {
        if (!has_any_capability(self::CAPABILITIES, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
    }

    /**
     * The axis, when its settings are valid.
     *
     * @return axis|null
     */
    public function axis(): ?axis {
        return axis::from_valid_options($this->records->options);
    }

    /**
     * Why the draft cannot be tried yet.
     *
     * @return string|null Message, null when it can be tried.
     */
    public function blocking_problem(): ?string {
        $hasaxis = mode::has_axis($this->records->mode);
        if ($hasaxis && !$this->axis()) {
            return get_string('authorfixaxis', 'qtype_timeline');
        }
        $real = array_filter($this->records->nodes, fn(\stdClass $node): bool => !$node->isdistractor);
        if (count($real) < 2) {
            return get_string('errornotenoughcards', 'qtype_timeline');
        }
        foreach ($real as $node) {
            if ($hasaxis && $node->targetpos === null) {
                return get_string('trynotarget', 'qtype_timeline', $node->title);
            }
        }
        if (mode::has_edges($this->records->mode) && !$this->records->edges) {
            return get_string('errornoedges', 'qtype_timeline');
        }
        return null;
    }

    /**
     * The question object. Card numbers follow the cards with a title, in form order.
     *
     * @param \context $context Context of the question bank.
     * @return \qtype_timeline_question
     */
    public function question(\context $context): \qtype_timeline_question {
        global $USER;
        $data = (object)[
            'id' => 0, 'category' => 0, 'contextid' => $context->id, 'parent' => 0, 'qtype' => 'timeline',
            'name' => '', 'questiontext' => '', 'questiontextformat' => FORMAT_HTML, 'generalfeedback' => '',
            'generalfeedbackformat' => FORMAT_HTML, 'defaultmark' => 1, 'length' => 1, 'penalty' => 0, 'stamp' => '',
            'timecreated' => time(), 'timemodified' => time(), 'createdby' => $USER->id, 'modifiedby' => $USER->id,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_DRAFT, 'versionid' => 0,
            'version' => 1, 'questionbankentryid' => 0, 'idnumber' => null, 'hints' => [],
            'options' => $this->records->to_draft_options(),
        ];
        return \question_bank::get_qtype('timeline')->make_question($data);
    }

    /**
     * Problems worth a look while editing; none of them stops the question from being saved.
     *
     * Cards without a valid position, positions a card cannot reach, tolerance
     * windows of neighbouring cards in the same lane that overlap, and cards
     * without any arrow.
     *
     * @return array[] Warnings: card number (0 for none) and message.
     */
    public function checks(): array {
        $axis = mode::has_axis($this->records->mode) ? $this->axis() : null;
        if (mode::has_axis($this->records->mode) && !$axis) {
            return [['card' => 0, 'message' => get_string('authorfixaxis', 'qtype_timeline')]];
        }
        $warnings = [];
        // Warnings name cards by their row on the form, as the author sees them.
        $rows = array_keys($this->records->nodes);
        $numbers = array_combine($rows, $rows);
        if ($axis) {
            $warnings = array_merge($this->position_checks($axis, $numbers), $this->overlap_checks($axis, $numbers));
        }
        if (mode::has_edges($this->records->mode)) {
            $linked = [];
            foreach ($this->records->edges as $edge) {
                $linked[$edge->fromrow] = $linked[$edge->torow] = true;
            }
            foreach ($this->records->nodes as $row => $node) {
                if (!$node->isdistractor && !isset($linked[$row])) {
                    $warnings[] = $this->warning($numbers[$row], $node, get_string('checknoarrow', 'qtype_timeline'));
                }
            }
        }
        usort($warnings, fn(array $a, array $b): int => $a['card'] <=> $b['card']);
        return $warnings;
    }

    /**
     * Cards without a valid position or with a position they cannot reach.
     *
     * @param axis $axis Axis.
     * @param int[] $numbers Card numbers by form row.
     * @return array[]
     */
    private function position_checks(axis $axis, array $numbers): array {
        $warnings = [];
        foreach ($this->records->nodes as $row => $node) {
            if ($node->isdistractor) {
                continue;
            }
            if ($node->targetpos === null) {
                $warnings[] = $this->warning($numbers[$row], $node, get_string('checknotarget', 'qtype_timeline'));
                continue;
            }
            foreach ([[$node->targetpos, $node->tolerance], [$node->targetend, $node->endtolerance]] as [$value, $tolerance]) {
                if ($value === null) {
                    continue;
                }
                if ($value < $axis->min || $value > $axis->max) {
                    $message = get_string('errortargetrange', 'qtype_timeline');
                } else if (!$axis->is_reachable((float)$value, (float)$tolerance)) {
                    $message = get_string('errorunreachable', 'qtype_timeline', $axis->reachable_hint((float)$value));
                } else {
                    continue;
                }
                $warnings[] = $this->warning($numbers[$row], $node, $message);
            }
        }
        return $warnings;
    }

    /**
     * Neighbouring cards in the same lane whose tolerance windows overlap.
     *
     * A card placed where the windows overlap counts as right for both, so the
     * order of the two cards does not matter any more.
     *
     * @param axis $axis Axis.
     * @param int[] $numbers Card numbers by form row.
     * @return array[]
     */
    private function overlap_checks(axis $axis, array $numbers): array {
        $bylane = [];
        foreach ($this->records->nodes as $row => $node) {
            if (!$node->isdistractor && $node->targetpos !== null) {
                $bylane[mode::has_lanes($this->records->mode) ? (int)$node->lanerow : 0][] = $row;
            }
        }
        $warnings = [];
        foreach ($bylane as $rows) {
            usort($rows, fn(int $a, int $b): int => $this->records->nodes[$a]->targetpos <=> $this->records->nodes[$b]->targetpos);
            $count = count($rows);
            for ($i = 1; $i < $count; $i++) {
                $left = $this->records->nodes[$rows[$i - 1]];
                $right = $this->records->nodes[$rows[$i]];
                $leftend = $axis->grading_target((float)$left->targetpos, (float)$left->tolerance) + $left->tolerance;
                $rightstart = $axis->grading_target((float)$right->targetpos, (float)$right->tolerance) - $right->tolerance;
                if ($leftend >= $rightstart - axis::EPSILON) {
                    $other = get_string('cardnumbertitle', 'qtype_timeline', ['number' => $numbers[$rows[$i]],
                        'title' => $right->title]);
                    $message = get_string('checkoverlap', 'qtype_timeline', $other);
                    $warnings[] = $this->warning($numbers[$rows[$i - 1]], $left, $message);
                }
            }
        }
        return $warnings;
    }

    /**
     * A warning about a card.
     *
     * @param int $number Card number.
     * @param \stdClass $node Card row.
     * @param string $message Message.
     * @return array
     */
    private function warning(int $number, \stdClass $node, string $message): array {
        return [
            'card' => $number,
            'message' => get_string('cardnumbertitle', 'qtype_timeline', ['number' => $number, 'title' => $node->title])
                . ': ' . $message,
        ];
    }
}
