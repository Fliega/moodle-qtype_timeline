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
 * A table of cards pasted from a spreadsheet or read from a CSV file, checked row by row.
 *
 * Columns, in this order unless the first row names them: title, position,
 * end, tolerance, lane, distractor, feedback. A header row may also name an
 * "end tolerance" column. Cells are separated by tabs (as copied from a
 * spreadsheet), semicolons or commas, whichever the first line uses.
 *
 * Nothing is added while any row has an error; {@see self::$rows} tells the
 * author what to fix.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card_table {
    /** @var string[] Columns in the order used when there is no header row. */
    public const COLUMNS = ['title', 'position', 'end', 'tolerance', 'lane', 'distractor', 'feedback'];

    /** @var int Most characters read. */
    public const MAX_LENGTH = 100000;

    /** @var int Most rows read. */
    public const MAX_ROWS = 500;

    /** @var array Header names (lower case, English) per column. */
    private const ALIASES = [
        'title' => ['title', 'card', 'event', 'name'],
        'position' => ['position', 'target', 'start', 'date', 'time', 'value', 'when'],
        'end' => ['end', 'until', 'targetend', 'end position'],
        'tolerance' => ['tolerance', 'tol'],
        'endtolerance' => ['endtolerance', 'end tolerance'],
        'lane' => ['lane', 'track', 'swimlane'],
        'distractor' => ['distractor', 'decoy'],
        'feedback' => ['feedback'],
    ];

    /** @var string[] Cell values that mark a distractor. */
    private const YES = ['1', 'y', 'yes', 'true', 'x', '*', 'distractor', 'decoy'];

    /** @var string[] Cell values that mark a normal card. */
    private const NO = ['', '0', 'n', 'no', 'false', '-'];

    /** @var array[] Rows: line, title, position, end, tolerance, endtolerance, lane, distractor, feedback, errors. */
    public array $rows = [];

    /** @var string[] Lanes the table adds, by lane number (1-based form row). */
    public array $newlanes = [];

    /** @var string[] Errors that concern the whole table. */
    public array $errors = [];

    /**
     * Constructor.
     *
     * @param string $mode Timeline mode.
     * @param axis|null $axis Axis, null when the axis settings are not valid.
     * @param string[] $lanes Lane labels by lane number (1-based form row), empty rows included.
     * @param int $space How many cards may still be added.
     * @param int $maxlanes Most lanes a question may have.
     */
    public function __construct(
        /** @var string Timeline mode. */
        private readonly string $mode,
        /** @var axis|null Axis, null when the axis settings are not valid. */
        private readonly ?axis $axis,
        /** @var string[] Lane labels by lane number. */
        private readonly array $lanes,
        /** @var int How many cards may still be added. */
        private readonly int $space,
        /** @var int Most lanes a question may have. */
        private readonly int $maxlanes,
    ) {
    }

    /**
     * Reads and checks a table.
     *
     * @param string $text Table text.
     * @param string|null $delimiter Cell separator, null to take the one the first line uses.
     * @return self
     */
    public function read(string $text, ?string $delimiter = null): self {
        $this->rows = [];
        $this->newlanes = [];
        $this->errors = [];
        if (\core_text::strlen($text) > self::MAX_LENGTH) {
            $this->errors[] = get_string('importtoolong', 'qtype_timeline', self::MAX_LENGTH);
            return $this;
        }
        if (mode::has_axis($this->mode) && !$this->axis) {
            $this->errors[] = get_string('importfixaxis', 'qtype_timeline');
            return $this;
        }
        $lines = array_values(array_filter(
            array_map('rtrim', preg_split('/\R/u', $text)),
            fn(string $line): bool => trim($line) !== ''
        ));
        if (!$lines) {
            $this->errors[] = get_string('importempty', 'qtype_timeline');
            return $this;
        }
        $delimiter = $delimiter ?? self::delimiter($lines[0]);
        $columns = self::COLUMNS;
        $first = 1;
        $header = $this->header(str_getcsv($lines[0], $delimiter, '"', ''));
        if ($header) {
            $columns = $header;
            array_shift($lines);
            $first = 2;
        }
        if (count($lines) > self::MAX_ROWS) {
            $this->errors[] = get_string('importtoomanyrows', 'qtype_timeline', self::MAX_ROWS);
            return $this;
        }
        foreach ($lines as $index => $line) {
            $cells = [];
            foreach (str_getcsv($line, $delimiter, '"', '') as $column => $cell) {
                if (isset($columns[$column])) {
                    $cells[$columns[$column]] = trim((string)$cell);
                }
            }
            $this->rows[] = $this->check_row($index + $first, $cells);
        }
        return $this;
    }

    /**
     * Whether the table can be added as it is.
     *
     * @return bool
     */
    public function is_valid(): bool {
        if ($this->errors || !$this->rows) {
            return false;
        }
        foreach ($this->rows as $row) {
            if ($row['errors']) {
                return false;
            }
        }
        return true;
    }

    /**
     * The separator the first line uses.
     *
     * @param string $line First line.
     * @return string
     */
    private static function delimiter(string $line): string {
        if (str_contains($line, "\t")) {
            return "\t";
        }
        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    /**
     * Columns named by a header row.
     *
     * @param string[] $cells First row.
     * @return string[]|null Column names by position, null when the row is not a header.
     */
    private function header(array $cells): ?array {
        $columns = [];
        foreach ($cells as $index => $cell) {
            $name = \core_text::strtolower(trim((string)$cell));
            foreach (self::ALIASES as $column => $aliases) {
                $local = \core_text::strtolower(get_string('importcolumn' . $column, 'qtype_timeline'));
                if (in_array($name, $aliases, true) || $name === $local) {
                    $columns[$index] = $column;
                    break;
                }
            }
        }
        // A single word such as "Event" may well be a card title; a header names at least two columns.
        return in_array('title', $columns, true) && count($columns) > 1 ? $columns : null;
    }

    /**
     * Checks one row.
     *
     * @param int $line Line number in the table.
     * @param string[] $cells Cells by column.
     * @return array
     */
    private function check_row(int $line, array $cells): array {
        $row = ['line' => $line, 'errors' => []];
        foreach (array_keys(self::ALIASES) as $column) {
            $row[$column] = $cells[$column] ?? '';
        }
        $row['title'] = clean_param($row['title'], PARAM_TEXT);
        $row['feedback'] = clean_param($row['feedback'], PARAM_TEXT);
        if ($row['title'] === '') {
            $row['errors'][] = get_string('importnotitle', 'qtype_timeline');
        } else if (\core_text::strlen($row['title']) > 255) {
            $row['errors'][] = get_string('importtitlelong', 'qtype_timeline');
        }
        $distractor = \core_text::strtolower($row['distractor']);
        $row['distractor'] = in_array($distractor, self::YES, true) ? 1 : 0;
        if (!$row['distractor'] && !in_array($distractor, self::NO, true)) {
            $row['errors'][] = get_string('importdistractor', 'qtype_timeline');
        }
        if (count($this->rows) >= $this->space) {
            $row['errors'][] = get_string('importnospace', 'qtype_timeline');
        }
        if ($this->axis && !$row['distractor']) {
            $row['errors'] = array_merge($row['errors'], $this->check_position($row));
        }
        $row['lanenumber'] = 0;
        if (mode::has_lanes($this->mode) && !$row['distractor']) {
            [$row['lanenumber'], $error] = $this->lane_number($row['lane']);
            if ($error !== null) {
                $row['errors'][] = $error;
            }
        }
        return $row;
    }

    /**
     * Checks the position, the end and both tolerances of a card.
     *
     * @param array $row Row.
     * @return string[] Errors.
     */
    private function check_position(array $row): array {
        $axis = $this->axis;
        $target = axis::parse_value($axis->type, $row['position']);
        if ($target === null) {
            return [get_string('errorinvalidvalue', 'qtype_timeline', get_string('valuehint' . $axis->type, 'qtype_timeline'))];
        }
        if ($target < $axis->min || $target > $axis->max) {
            return [get_string('errortargetrange', 'qtype_timeline')];
        }
        $tolerance = $row['tolerance'] === '' ? 0.0 : axis::parse_interval($axis->type, $row['tolerance']);
        if ($tolerance === null) {
            return [get_string('errornotnegative', 'qtype_timeline')];
        }
        if (!$axis->is_reachable($target, $tolerance)) {
            return [get_string('errorunreachable', 'qtype_timeline', $axis->reachable_hint($target))];
        }
        if ($row['end'] === '') {
            return [];
        }
        $end = axis::parse_value($axis->type, $row['end']);
        if ($end === null) {
            return [get_string('errorinvalidvalue', 'qtype_timeline', get_string('valuehint' . $axis->type, 'qtype_timeline'))];
        }
        if ($end > $axis->max) {
            return [get_string('errortargetrange', 'qtype_timeline')];
        }
        if ($end <= $target) {
            return [get_string('errorendbeforestart', 'qtype_timeline')];
        }
        // Without its own column the end is as strict as the start.
        $endtolerance = $row['endtolerance'] === '' ? $tolerance : axis::parse_interval($axis->type, $row['endtolerance']);
        if ($endtolerance === null) {
            return [get_string('errornotnegative', 'qtype_timeline')];
        }
        if (!$axis->is_reachable($end, $endtolerance)) {
            return [get_string('errorunreachable', 'qtype_timeline', $axis->reachable_hint($end))];
        }
        return [];
    }

    /**
     * Finds or adds the lane a cell names, by number or by label.
     *
     * @param string $cell Lane cell.
     * @return array [lane number or 0, error or null]
     */
    private function lane_number(string $cell): array {
        $lanes = array_replace(array_filter($this->lanes, fn($label) => trim((string)$label) !== ''), $this->newlanes);
        if ($cell === '') {
            return [0, $this->mode === mode::SWIMLANE ? get_string('errorcardlane', 'qtype_timeline') : null];
        }
        if (ctype_digit($cell)) {
            $number = (int)$cell;
            return isset($lanes[$number]) ? [$number, null] : [0, get_string('importnolane', 'qtype_timeline', $cell)];
        }
        foreach ($lanes as $number => $label) {
            if (\core_text::strtolower(trim((string)$label)) === \core_text::strtolower($cell)) {
                return [$number, null];
            }
        }
        if (count($lanes) >= $this->maxlanes) {
            return [0, get_string('importtoomanylanes', 'qtype_timeline', $this->maxlanes)];
        }
        if (\core_text::strlen($cell) > 255) {
            return [0, get_string('importtitlelong', 'qtype_timeline')];
        }
        // A new lane takes the first empty lane row.
        $number = 1;
        while (trim((string)($this->lanes[$number] ?? '')) !== '' || isset($this->newlanes[$number])) {
            $number++;
        }
        $this->newlanes[$number] = clean_param($cell, PARAM_TEXT);
        return [$number, null];
    }
}
