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
use qtype_timeline\local\grading_config;
use qtype_timeline\local\response;

/**
 * The standard axis strategy: tolerance window, falloff, order fallback and lanes.
 *
 * For each non-distractor card: full credit inside the tolerance window,
 * linear decay to zero over the falloff margin outside it, an optional
 * minimum credit for correct relative order, and a multiplier for the wrong
 * swimlane. The axis score is the weighted mean over those cards.
 *
 * Duration cards are scored either by both ends (the mean of the start and
 * end scores) or by their overlap with the right period (intersection over
 * union, full credit when both ends are within their tolerance). Order
 * fallback compares start values.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class axis_grader extends axis_strategy {
    /** @var array<int, true> Cards placed in the right order relative to their neighbours. */
    private array $ordered = [];

    /**
     * Position score of a single placement, before order fallback and lanes.
     *
     * @param float $value Student value.
     * @param float $target Target value.
     * @param float $tolerance Tolerance.
     * @param float $falloff Falloff margin.
     * @return float From 0 to 1.
     */
    public static function position_score(float $value, float $target, float $tolerance, float $falloff): float {
        // The epsilon absorbs float noise from snapping (1789.1 - 0.1 etc.).
        $outside = abs($value - $target) - $tolerance - axis::EPSILON;
        if ($outside <= 0) {
            return 1.0;
        }
        if ($falloff <= 0) {
            return 0.0;
        }
        return max(0.0, min(1.0, 1 - $outside / $falloff));
    }

    /**
     * Overlap score of a placed period: intersection over union of the two periods.
     *
     * @param float $start Placed start.
     * @param float $end Placed end.
     * @param float $targetstart Right start.
     * @param float $targetend Right end.
     * @return float From 0 to 1.
     */
    public static function overlap_score(float $start, float $end, float $targetstart, float $targetend): float {
        $union = max($end, $targetend) - min($start, $targetstart);
        if ($union <= axis::EPSILON) {
            // Both periods are the same single point.
            return 1.0;
        }
        $intersection = max(0.0, min($end, $targetend) - max($start, $targetstart));
        return max(0.0, min(1.0, $intersection / $union));
    }

    /**
     * Scores where a card was placed, before order fallback and lanes.
     *
     * @param card $card Card with a target.
     * @param array $place Placement from the response.
     * @return float From 0 to 1.
     */
    private function score_place(card $card, array $place): float {
        // With snapping, a card may not be able to reach its target: grade against the nearest place it can reach.
        $target = $this->axis->grading_target($card->target, $card->tolerance);
        $start = self::position_score($place['x'], $target, $card->tolerance, $this->config->falloff);
        if (!$card->is_duration()) {
            return $start;
        }
        $targetend = $this->axis->grading_target($card->targetend, $card->endtolerance);
        $x2 = $place['x2'] ?? $place['x'];
        $end = self::position_score($x2, $targetend, $card->endtolerance, $this->config->falloff);
        if ($start >= 1.0 && $end >= 1.0) {
            return 1.0;
        }
        if ($this->config->intervalscoring === grading_config::INTERVAL_OVERLAP) {
            return self::overlap_score($place['x'], $x2, $target, $targetend);
        }
        return ($start + $end) / 2;
    }

    #[\Override]
    protected function prepare(array $cards, response $response): void {
        $this->ordered = $this->ordered_cards($cards, $response);
    }

    #[\Override]
    protected function score_card(card $card, array $place): card_result {
        $pos = $this->score_place($card, $place);
        [$delta, $enddelta] = $this->deltas($card, $place);
        $status = $pos >= 1.0 ? card_result::CORRECT : ($pos > 0 ? card_result::NEAR : card_result::INCORRECT);
        if ($pos < $this->config->ordercredit && $this->config->orderfallback && isset($this->ordered[$card->number])) {
            $pos = $this->config->ordercredit;
            $status = card_result::ORDERED;
        }
        $lanecorrect = $this->lane_correct($card, $place);
        if ($lanecorrect === false) {
            $pos *= $this->config->lanemultiplier;
        }
        return new card_result($card->number, $status, $pos, $delta, $lanecorrect, $enddelta);
    }

    /**
     * Finds the cards placed in the correct order relative to their neighbours.
     *
     * Neighbours are the previous and next card by target value. A card counts
     * as ordered when at least one neighbour is placed and every placed
     * neighbour sits on the correct side of it. Neighbours with the same
     * target may be in either order.
     *
     * @param card[] $cards Cards with a target, distractors left out.
     * @param response $response Response.
     * @return array<int, true> Card numbers that are in order.
     */
    private function ordered_cards(array $cards, response $response): array {
        if (!$this->config->orderfallback) {
            return [];
        }
        $sequence = array_values($cards);
        usort($sequence, fn(card $a, card $b) => [$a->target, $a->number] <=> [$b->target, $b->number]);
        $ordered = [];
        foreach ($sequence as $index => $card) {
            $place = $response->get_placement($card->number);
            if (!$place) {
                continue;
            }
            $checked = 0;
            $ok = true;
            foreach ([$index - 1, $index + 1] as $n) {
                if (!isset($sequence[$n])) {
                    continue;
                }
                $other = $sequence[$n];
                $otherplace = $response->get_placement($other->number);
                if (!$otherplace) {
                    continue;
                }
                $checked++;
                $expected = $this->axis->grading_target($card->target, $card->tolerance)
                    <=> $this->axis->grading_target($other->target, $other->tolerance);
                $actual = $place['x'] <=> $otherplace['x'];
                if ($expected !== 0 && $actual !== $expected) {
                    $ok = false;
                }
            }
            if ($checked > 0 && $ok) {
                $ordered[$card->number] = true;
            }
        }
        return $ordered;
    }
}
