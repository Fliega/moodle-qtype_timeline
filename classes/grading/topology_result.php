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

use qtype_timeline\local\link;

/**
 * Result of topology grading.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class topology_result {
    /**
     * Constructor.
     *
     * @param float $score F1 score from 0 to 1.
     * @param float $precision Weighted precision.
     * @param float $recall Weighted recall.
     * @param edge_result[] $edges Results for the student arrows.
     * @param link[] $missed Expected arrows the student did not draw.
     */
    public function __construct(
        /** @var float F1 score from 0 to 1. */
        public readonly float $score,
        /** @var float Weighted precision. */
        public readonly float $precision,
        /** @var float Weighted recall. */
        public readonly float $recall,
        /** @var edge_result[] Results for the student arrows. */
        public readonly array $edges,
        /** @var link[] Expected arrows the student did not draw. */
        public readonly array $missed,
    ) {
    }
}
