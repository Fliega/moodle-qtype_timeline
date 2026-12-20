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
 * Result of axis grading.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class axis_result {
    /**
     * Constructor.
     *
     * @param float $score Weighted axis score from 0 to 1.
     * @param card_result[] $cards Results keyed by card number.
     * @param int $placeddistractors Number of distractors placed on the canvas.
     */
    public function __construct(
        /** @var float Weighted axis score from 0 to 1. */
        public readonly float $score,
        /** @var card_result[] Results keyed by card number. */
        public readonly array $cards,
        /** @var int Number of distractors placed on the canvas. */
        public readonly int $placeddistractors,
    ) {
    }
}
