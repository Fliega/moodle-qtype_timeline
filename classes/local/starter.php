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
 * Sample questions, one per mode, that fill an empty editing form.
 *
 * Card tables, lanes and arrow labels are language strings, so starters
 * appear in the language of the author. Cards are read with
 * {@see card_table}, the same reader the table import uses.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class starter {
    /** @var array Settings of each starter: options, grading rules and arrows [from, to, label index]. */
    private const STARTERS = [
        'history' => [
            'options' => ['timelinemode' => mode::SCALE, 'axistype' => axis::TYPE_DATE, 'axismin' => '1750', 'axismax' => '1850',
                'axisunit' => '', 'tickinterval' => '10', 'minortickinterval' => '1'],
            'rules' => ['falloff' => '5', 'orderfallback' => 1],
            'edges' => [],
        ],
        'project' => [
            'options' => ['timelinemode' => mode::SWIMLANE, 'axistype' => axis::TYPE_STEPS, 'axismin' => '1', 'axismax' => '12',
                'axisunit' => 'Week', 'tickinterval' => '1', 'minortickinterval' => ''],
            'rules' => ['falloff' => '2', 'intervalscoring' => grading_config::INTERVAL_OVERLAP],
            'edges' => [],
        ],
        'pathway' => [
            'options' => ['timelinemode' => mode::CAUSAL, 'axistype' => axis::TYPE_NONE, 'axismin' => '', 'axismax' => '',
                'axisunit' => '', 'tickinterval' => '', 'minortickinterval' => ''],
            'rules' => ['transitive' => 1],
            'edges' => [[1, 2, 0], [2, 3, 0], [2, 4, 0], [2, 5, 1]],
        ],
        'incident' => [
            'options' => ['timelinemode' => mode::HYBRID, 'axistype' => axis::TYPE_DATETIME, 'axismin' => '02:00',
                'axismax' => '04:00', 'axisunit' => '', 'tickinterval' => '30 min', 'minortickinterval' => '5 min',
                'axisweightpercent' => '60'],
            'rules' => ['falloff' => '15 min'],
            'edges' => [[1, 2, 0], [2, 3, 2], [4, 5, 3]],
        ],
    ];

    /**
     * Names of the starters.
     *
     * @return string[]
     */
    public static function names(): array {
        return array_keys(self::STARTERS);
    }

    /**
     * The starters for a select menu.
     *
     * @return string[] Display names by starter name.
     */
    public static function menu(): array {
        $menu = [];
        foreach (self::names() as $name) {
            $menu[$name] = get_string('starter' . $name, 'qtype_timeline');
        }
        return $menu;
    }

    /**
     * Form fields of a starter.
     *
     * @param string $name Starter name.
     * @return array Field values; repeated fields as lists by row.
     */
    public static function form_fields(string $name): array {
        $starter = self::STARTERS[$name] ?? null;
        if ($starter === null) {
            throw new \coding_exception('Unknown starter: ' . $name);
        }
        $string = fn(string $suffix): string => get_string('starter' . $name . $suffix, 'qtype_timeline');
        $lines = fn(string $suffix): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', $string($suffix)))));

        $fields = $starter['options'] + ['snaptoticks' => 1, 'orientation' => orientation::HORIZONTAL, 'shufflecards' => 1];
        $fields += $starter['rules'];
        $fields['name'] = $string('name');
        $fields['questiontext'] = ['text' => '<p>' . s($string('text')) . '</p>', 'format' => FORMAT_HTML];

        $mode = $fields['timelinemode'];
        $lanes = [];
        foreach ($mode === mode::SWIMLANE ? $lines('lanes') : [] as $index => $label) {
            $lanes[$index + 1] = $label;
            $fields['lanelabel'][$index] = $label;
            $fields['lanecolor'][$index] = '';
        }
        $axis = mode::has_axis($mode) ? axis::from_options((object)$fields) : null;
        $table = (new card_table($mode, $axis, $lanes, \qtype_timeline::MAX_CARDS_LIMIT, \qtype_timeline::MAX_LANES_LIMIT))
            ->read($string('cards'), ';');
        if (!$table->is_valid()) {
            throw new \coding_exception('Starter ' . $name . ' has an invalid card table.');
        }
        $fields += form_tools::card_fields($table->rows, 0);
        if ($mode === mode::CAUSAL) {
            // Spread the cards over the canvas so the arrows are visible from the start.
            foreach (array_keys($table->rows) as $row) {
                $fields['nodelayoutx'][$row] = (string)(0.15 + 0.35 * ($row % 3));
                $fields['nodelayouty'][$row] = (string)(0.2 + 0.45 * intdiv($row, 3));
            }
        }
        $labels = mode::has_edges($mode) ? $lines('labels') : [];
        $fields['relationtypes'] = implode("\n", $labels);
        foreach ($starter['edges'] as $row => [$from, $to, $label]) {
            $fields['edgefrom'][$row] = $from;
            $fields['edgeto'][$row] = $to;
            $fields['edgelabel'][$row] = $labels[$label] ?? '';
            $fields['edgeweight'][$row] = '1';
            $fields['edgefeedback'][$row] = '';
        }
        return $fields;
    }
}
