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

use qtype_timeline\local\axis;
use qtype_timeline\local\card;

/**
 * All or nothing per card: full credit inside the tolerance window (both ends
 * for a period, and the right lane where lanes count), nothing otherwise.
 *
 * The falloff margin, order fallback and lane multiplier do not apply.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class axis_allornothing extends axis_strategy {
    #[\Override]
    protected function score_card(card $card, array $place): card_result {
        [$delta, $enddelta] = $this->deltas($card, $place);
        $inside = abs($delta) <= $card->tolerance + axis::EPSILON
            && ($enddelta === null || abs($enddelta) <= $card->endtolerance + axis::EPSILON);
        $lanecorrect = $this->lane_correct($card, $place);
        $score = $inside && $lanecorrect !== false ? 1.0 : 0.0;
        $status = $inside ? card_result::CORRECT : card_result::INCORRECT;
        return new card_result($card->number, $status, $score, $delta, $lanecorrect, $enddelta);
    }
}
