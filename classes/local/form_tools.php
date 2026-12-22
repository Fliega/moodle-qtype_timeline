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
 * Authoring tools of the editing form that change many fields at once.
 *
 * Each tool is a button that does not submit the form. It reads what the
 * author has entered so far and returns new values for the fields, which the
 * form shows instead of the submitted ones. Nothing is saved until the author
 * saves the question.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class form_tools {
    /** @var string[] Buttons of the tools. */
    public const BUTTONS = ['importcheck', 'importadd', 'applystarter', 'applypreset', 'bulkapply', 'sortcards'];

    /** @var string[] Section (form header) of each button. */
    public const SECTIONS = ['importcheck' => 'importheader', 'importadd' => 'importheader', 'applystarter' => 'importheader',
        'applypreset' => 'edgesheader', 'bulkapply' => 'bulkheader', 'sortcards' => 'bulkheader'];

    /** @var array Values of an empty card row. */
    private const EMPTY_CARD = ['nodetitle' => '', 'nodedistractor' => 0, 'nodetarget' => '', 'nodetolerance' => '0',
        'nodetargetend' => '', 'nodeendtolerance' => '', 'nodelane' => 0, 'nodeweight' => '1', 'nodelayoutx' => '',
        'nodelayouty' => '', 'nodekey' => ''];

    /** @var string[] Editor fields of a card row. */
    private const CARD_EDITORS = ['nodecontent', 'nodefeedback'];

    /** @var array Values of an empty lane row. */
    private const EMPTY_LANE = ['lanelabel' => '', 'lanecolor' => ''];

    /** @var array Values of an empty arrow row. */
    private const EMPTY_EDGE = ['edgefrom' => 0, 'edgeto' => 0, 'edgelabel' => '', 'edgeweight' => '1', 'edgefeedback' => ''];

    /** @var array New field values: scalars, or lists by row for repeated fields. */
    public array $changes = [];

    /** @var int[] Rows the repeated blocks need: numcards, numlanes, numedges. */
    public array $rows = [];

    /** @var array[] Messages for the author: text and type (success, info or error). */
    public array $messages = [];

    /** @var card_table|null Checked table to show as a preview. */
    public ?card_table $table = null;

    /**
     * Constructor.
     *
     * @param array $data Submitted form data.
     * @param int $maxcards Card limit.
     * @param int $maxlanes Lane limit.
     */
    public function __construct(
        /** @var array Submitted form data. */
        private readonly array $data,
        /** @var int Card limit. */
        private readonly int $maxcards,
        /** @var int Lane limit. */
        private readonly int $maxlanes,
    ) {
    }

    /**
     * Runs the tool of a button.
     *
     * @param string $button Button name, one of {@see self::BUTTONS}.
     * @return self
     */
    public function run(string $button): self {
        match ($button) {
            'importcheck' => $this->import(false),
            'importadd' => $this->import(true),
            'applystarter' => $this->starter(),
            'applypreset' => $this->preset(),
            'bulkapply' => $this->bulk(),
            'sortcards' => $this->sort(),
        };
        return $this;
    }

    /**
     * Form values of checked table rows.
     *
     * @param array[] $rows Rows of a {@see card_table}.
     * @param int $first Form row of the first card.
     * @return array Lists by row.
     */
    public static function card_fields(array $rows, int $first): array {
        $fields = [];
        foreach (array_values($rows) as $index => $card) {
            $row = $first + $index;
            $values = [
                'nodetitle' => $card['title'],
                'nodedistractor' => $card['distractor'],
                'nodetarget' => $card['distractor'] ? '' : $card['position'],
                'nodetolerance' => $card['distractor'] || $card['tolerance'] === '' ? '0' : $card['tolerance'],
                'nodetargetend' => $card['distractor'] ? '' : $card['end'],
                'nodeendtolerance' => $card['distractor'] || $card['end'] === '' ? ''
                    : ($card['endtolerance'] !== '' ? $card['endtolerance'] : ($card['tolerance'] ?: '0')),
                'nodelane' => $card['lanenumber'],
                'nodeweight' => '1',
                'nodelayoutx' => '',
                'nodelayouty' => '',
                'nodekey' => '',
                'nodecontent' => ['text' => '', 'format' => FORMAT_HTML],
                'nodefeedback' => ['text' => $card['feedback'] === '' ? '' : '<p>' . s($card['feedback']) . '</p>',
                    'format' => FORMAT_HTML],
            ];
            foreach ($values as $field => $value) {
                $fields[$field][$row] = $value;
            }
        }
        return $fields;
    }

    /**
     * The axis of the submitted settings.
     *
     * @return axis|null Null when the settings are not valid or the mode has no axis.
     */
    private function axis(): ?axis {
        return axis::from_valid_options((object)$this->data);
    }

    /**
     * Rows of a repeated field that hold a value.
     *
     * @param string $field Field name.
     * @return int[] Form rows (0-based).
     */
    private function filled(string $field): array {
        $rows = [];
        foreach ((array)($this->data[$field] ?? []) as $row => $value) {
            if (is_scalar($value) && trim((string)$value) !== '') {
                $rows[] = (int)$row;
            }
        }
        return $rows;
    }

    /**
     * Number of rows a repeated block was submitted with.
     *
     * @param string $field A field of the block.
     * @return int
     */
    private function submitted_rows(string $field): int {
        $rows = array_keys((array)($this->data[$field] ?? []));
        return $rows ? max(array_map('intval', $rows)) + 1 : 0;
    }

    /**
     * Adds a message.
     *
     * @param string $identifier String identifier.
     * @param string $type success, info or error.
     * @param mixed $a String parameter.
     */
    private function say(string $identifier, string $type, mixed $a = null): void {
        $this->messages[] = ['text' => get_string($identifier, 'qtype_timeline', $a), 'type' => $type];
    }

    /**
     * Checks a pasted table and adds its cards when asked to and when every row is right.
     *
     * @param bool $add Whether to add the cards.
     */
    private function import(bool $add): void {
        $mode = mode::clean($this->data['timelinemode'] ?? null);
        $lanes = [];
        foreach ((array)($this->data['lanelabel'] ?? []) as $row => $label) {
            $lanes[(int)$row + 1] = trim((string)$label);
        }
        $filled = $this->filled('nodetitle');
        $table = new card_table($mode, $this->axis(), $lanes, max(0, $this->maxcards - count($filled)), $this->maxlanes);
        $table->read((string)($this->data['importtable'] ?? ''));
        if (!$table->is_valid()) {
            $this->table = $table;
            $this->say('importhaserrors', 'error');
            return;
        }
        if (!$add) {
            $this->table = $table;
            $this->say('importready', 'info', count($table->rows));
            return;
        }
        $first = $filled ? max($filled) + 1 : 0;
        $this->changes = self::card_fields($table->rows, $first);
        foreach ($table->newlanes as $number => $label) {
            $this->changes['lanelabel'][$number - 1] = $label;
            $this->changes['lanecolor'][$number - 1] = '';
        }
        $this->changes['importtable'] = '';
        $this->rows['numcards'] = $first + count($table->rows);
        if ($table->newlanes) {
            $this->rows['numlanes'] = max(array_keys($table->newlanes));
        }
        $this->say('importadded', 'success', count($table->rows));
    }

    /**
     * Fills the form with a sample question.
     */
    private function starter(): void {
        $name = (string)($this->data['starter'] ?? '');
        if (!in_array($name, starter::names(), true)) {
            $this->say('starternone', 'error');
            return;
        }
        $fields = starter::form_fields($name);
        // Keep what the author has already named and written.
        if (trim((string)($this->data['name'] ?? '')) !== '') {
            unset($fields['name']);
        }
        $text = $this->data['questiontext'] ?? [];
        if (is_array($text) && trim(html_to_text((string)($text['text'] ?? ''), 0, false)) !== '') {
            unset($fields['questiontext']);
        } else if (is_array($text) && !empty($text['itemid'])) {
            $fields['questiontext']['itemid'] = (int)$text['itemid'];
        }
        $blocks = [
            ['nodetitle', self::EMPTY_CARD + array_fill_keys(self::CARD_EDITORS, ['text' => '', 'format' => FORMAT_HTML]),
                'numcards'],
            ['lanelabel', self::EMPTY_LANE, 'numlanes'],
            ['edgefrom', self::EMPTY_EDGE, 'numedges'],
        ];
        foreach ($blocks as [$key, $empty, $counter]) {
            $used = count($fields[$key] ?? []);
            for ($row = $used; $row < $this->submitted_rows($key); $row++) {
                foreach ($empty as $field => $value) {
                    $fields[$field][$row] = $value;
                }
            }
            $this->rows[$counter] = $used;
        }
        $this->changes = $fields;
        $this->say('starterapplied', 'success', get_string('starter' . $name, 'qtype_timeline'));
    }

    /**
     * Replaces the arrow labels with a preset.
     */
    private function preset(): void {
        $presets = label_presets::all();
        $name = (string)($this->data['labelpreset'] ?? '');
        if (!isset($presets[$name])) {
            $this->say('presetnone', 'error');
            return;
        }
        $this->changes['relationtypes'] = implode("\n", $presets[$name]);
        $this->say('presetapplied', 'success', $name);
    }

    /**
     * Gives the selected cards the same tolerance, lane or weight.
     */
    private function bulk(): void {
        $filled = $this->filled('nodetitle');
        $rows = array_values(array_intersect(
            array_map(fn($number) => (int)$number - 1, (array)($this->data['bulkcards'] ?? [])),
            $filled
        ));
        if (!$rows) {
            $this->say('bulknocards', 'error');
            return;
        }
        $values = [];
        $tolerance = trim((string)($this->data['bulktolerance'] ?? ''));
        if ($tolerance !== '') {
            $type = $this->axis()?->type;
            if ($type === null || axis::parse_interval($type, $tolerance) === null) {
                $this->say($type === null ? 'importfixaxis' : 'errornotnegative', 'error');
                return;
            }
            $values['nodetolerance'] = $tolerance;
        }
        $lane = (int)($this->data['bulklane'] ?? -1);
        if ($lane >= 0) {
            if ($lane > 0 && trim((string)($this->data['lanelabel'][$lane - 1] ?? '')) === '') {
                $this->say('errorcardlane', 'error');
                return;
            }
            $values['nodelane'] = $lane;
        }
        $weight = trim((string)($this->data['bulkweight'] ?? ''));
        if ($weight !== '') {
            if (axis::parse_interval(axis::TYPE_NUMERIC, $weight) === null) {
                $this->say('errornotnegative', 'error');
                return;
            }
            $values['nodeweight'] = $weight;
        }
        if (!$values) {
            $this->say('bulknothing', 'error');
            return;
        }
        foreach ($rows as $row) {
            foreach ($values as $field => $value) {
                $this->changes[$field][$row] = $value;
            }
        }
        $this->changes['bulkcards'] = [];
        $this->say('bulkdone', 'success', count($rows));
    }

    /**
     * Sorts the cards by their target. Distractors and cards without a valid target go last.
     */
    private function sort(): void {
        $axis = $this->axis();
        if (!$axis) {
            $this->say('importfixaxis', 'error');
            return;
        }
        $slots = $this->filled('nodetitle');
        $keys = [];
        foreach ($slots as $index => $row) {
            $target = empty($this->data['nodedistractor'][$row])
                ? axis::parse_value($axis->type, (string)($this->data['nodetarget'][$row] ?? '')) : null;
            $keys[$row] = [$target === null ? 1 : 0, $target ?? 0.0, $index];
        }
        $order = $slots;
        usort($order, fn(int $a, int $b): int => $keys[$a] <=> $keys[$b]);
        if ($order === $slots) {
            $this->say('sortunchanged', 'info');
            return;
        }
        $numbers = [];
        $fields = array_merge(array_keys(self::EMPTY_CARD), self::CARD_EDITORS);
        foreach ($order as $index => $oldrow) {
            $newrow = $slots[$index];
            $numbers[$oldrow + 1] = $newrow + 1;
            foreach ($fields as $field) {
                $this->changes[$field][$newrow] = $this->data[$field][$oldrow] ?? self::EMPTY_CARD[$field] ?? '';
            }
        }
        foreach (['edgefrom', 'edgeto'] as $field) {
            foreach ((array)($this->data[$field] ?? []) as $row => $number) {
                $this->changes[$field][$row] = $numbers[(int)$number] ?? (int)$number;
            }
        }
        $this->say('sortdone', 'success');
    }
}
