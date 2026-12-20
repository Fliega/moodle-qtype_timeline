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

namespace qtype_timeline\grading;

/**
 * Final grading outcome of one response.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_result {
    /**
     * Constructor.
     *
     * @param float $fraction Final fraction from 0 to 1.
     * @param axis_result|null $axis Axis outcome, null in causal mode.
     * @param topology_result|null $topology Topology outcome, null in scale and swimlane modes.
     * @param int $placeddistractors Number of distractors placed.
     * @param float $penalty Total distractor deduction.
     */
    public function __construct(
        /** @var float Final fraction from 0 to 1. */
        public readonly float $fraction,
        /** @var axis_result|null Axis outcome, null in causal mode. */
        public readonly ?axis_result $axis,
        /** @var topology_result|null Topology outcome, null in scale and swimlane modes. */
        public readonly ?topology_result $topology,
        /** @var int Number of distractors placed. */
        public readonly int $placeddistractors,
        /** @var float Total distractor deduction. */
        public readonly float $penalty,
    ) {
    }

    /**
     * Number of correct parts and total parts, for "You have N parts correct".
     *
     * Parts are the non-distractor cards (axis modes) plus the expected arrows (causal modes).
     *
     * @param int $numlinks Number of expected arrows.
     * @return int[] [right, total]
     */
    public function count_parts(int $numlinks): array {
        $right = 0;
        $total = 0;
        if ($this->axis) {
            foreach ($this->axis->cards as $card) {
                if (in_array($card->status, [card_result::DISTRACTOR_OK, card_result::DISTRACTOR_PLACED], true)) {
                    continue;
                }
                $total++;
                if ($card->is_fully_correct()) {
                    $right++;
                }
            }
        }
        if ($this->topology) {
            $total += $numlinks;
            foreach ($this->topology->edges as $edge) {
                if ($edge->status === edge_result::CORRECT) {
                    $right++;
                }
            }
        }
        return [$right, $total];
    }
}
