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
 * Outcome for one student arrow after topology grading.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class edge_result {
    /** @var string Right direction and label. */
    public const CORRECT = 'correct';
    /** @var string Right direction, wrong label. */
    public const WRONG_LABEL = 'wronglabel';
    /** @var string Shortcut over an expected chain (A to C instead of A to B to C). */
    public const TRANSITIVE = 'transitive';
    /** @var string Not an expected arrow. */
    public const INCORRECT = 'incorrect';

    /**
     * Constructor.
     *
     * @param int $from Cause card number.
     * @param int $to Effect card number.
     * @param int $label Label index chosen by the student, -1 for none.
     * @param string $status One of the status constants.
     * @param float $credit Credit from 0 to 1 (before weighting).
     */
    public function __construct(
        /** @var int Cause card number. */
        public readonly int $from,
        /** @var int Effect card number. */
        public readonly int $to,
        /** @var int Label index chosen by the student, -1 for none. */
        public readonly int $label,
        /** @var string One of the status constants. */
        public readonly string $status,
        /** @var float Credit from 0 to 1 (before weighting). */
        public readonly float $credit,
    ) {
    }

    /**
     * Key identifying the direction of the arrow.
     *
     * @return string
     */
    public function key(): string {
        return $this->from . '>' . $this->to;
    }
}
