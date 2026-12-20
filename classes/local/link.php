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
 * One expected cause-and-effect arrow of a timeline question.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class link {
    /**
     * Constructor.
     *
     * @param int $from Number of the cause card.
     * @param int $to Number of the effect card.
     * @param string $label Expected relationship label, empty when labels are not used.
     * @param float $weight Relative weight of the arrow.
     * @param string $feedback Plain text feedback shown on the arrow in review.
     */
    public function __construct(
        /** @var int Number of the cause card. */
        public readonly int $from,
        /** @var int Number of the effect card. */
        public readonly int $to,
        /** @var string Expected relationship label, empty when labels are not used. */
        public readonly string $label = '',
        /** @var float Relative weight of the arrow. */
        public readonly float $weight = 1.0,
        /** @var string Plain text feedback shown on the arrow in review. */
        public readonly string $feedback = '',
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
