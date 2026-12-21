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

namespace qtype_timeline\local;

use stdClass;

/**
 * Adds position numbers to stored cards and arrows.
 *
 * Lane and card ids change on every restore, their 1-based position does not.
 * Restore compares questions with these numbers instead of the ids.
 *
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class numbering {
    /**
     * Sets lanenumber on cards, fromnumber and tonumber on arrows (0 when the reference is broken).
     *
     * @param stdClass $options Options with lanes, nodes and edges in display order.
     * @return void
     */
    public static function apply(stdClass $options): void {
        $lanes = self::positions($options->lanes);
        $nodes = self::positions($options->nodes);
        foreach ($options->nodes as $node) {
            $node->lanenumber = $lanes[(int)$node->laneid] ?? 0;
        }
        foreach ($options->edges as $edge) {
            $edge->fromnumber = $nodes[(int)$edge->fromnodeid] ?? 0;
            $edge->tonumber = $nodes[(int)$edge->tonodeid] ?? 0;
        }
    }

    /**
     * Maps record ids to their 1-based position.
     *
     * @param stdClass[] $records Records in display order.
     * @return int[]
     */
    private static function positions(array $records): array {
        $positions = [];
        foreach ($records as $record) {
            $positions[(int)$record->id] = count($positions) + 1;
        }
        return $positions;
    }
}
