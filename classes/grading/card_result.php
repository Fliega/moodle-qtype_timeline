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
 * Outcome for one card after axis grading.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card_result {
    /** @var string Placed within tolerance. */
    public const CORRECT = 'correct';
    /** @var string Outside tolerance but inside the falloff margin (partial credit). */
    public const NEAR = 'near';
    /** @var string Wrong position, partial credit for correct relative order. */
    public const ORDERED = 'ordered';
    /** @var string Wrong position, no credit. */
    public const INCORRECT = 'incorrect';
    /** @var string Card left in the bank. */
    public const UNPLACED = 'unplaced';
    /** @var string Distractor placed on the canvas (penalised). */
    public const DISTRACTOR_PLACED = 'distractorplaced';
    /** @var string Distractor correctly left in the bank. */
    public const DISTRACTOR_OK = 'distractorok';

    /**
     * Constructor.
     *
     * @param int $number Card number.
     * @param string $status One of the status constants.
     * @param float $score Credit from 0 to 1 (before weighting).
     * @param float|null $delta Student value minus target, null when not placed.
     * @param bool|null $lanecorrect Whether the lane is right, null when lanes are not graded.
     * @param float|null $enddelta Student end minus target end of a duration card, null for other cards.
     */
    public function __construct(
        /** @var int Card number. */
        public readonly int $number,
        /** @var string One of the status constants. */
        public readonly string $status,
        /** @var float Credit from 0 to 1 (before weighting). */
        public readonly float $score,
        /** @var float|null Student value minus target, null when not placed. */
        public readonly ?float $delta = null,
        /** @var bool|null Whether the lane is right, null when lanes are not graded. */
        public readonly ?bool $lanecorrect = null,
        /** @var float|null Student end minus target end of a duration card, null for other cards. */
        public readonly ?float $enddelta = null,
    ) {
    }

    /**
     * Whether the card is fully right (position and lane, or a distractor left alone).
     *
     * @return bool
     */
    public function is_fully_correct(): bool {
        return ($this->status === self::CORRECT && $this->lanecorrect !== false) || $this->status === self::DISTRACTOR_OK;
    }
}
