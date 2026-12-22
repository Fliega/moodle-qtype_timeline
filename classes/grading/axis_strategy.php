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
 * What all axis strategies share: distractors, unplaced cards and the weighted mean.
 *
 * A placed distractor scores 0 and counts towards the distractor penalty; it
 * does not enter the axis score. Every other card with a target is scored by
 * the strategy, and the axis score is the mean weighted by card weight (the
 * plain mean when all weights are zero).
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class axis_strategy implements axis_scoring {
    /**
     * Constructor.
     *
     * @param axis $axis Axis of the question.
     * @param grading_config $config Grading rules.
     * @param bool $uselanes Whether lanes are graded (swimlane mode, or hybrid mode with lanes).
     */
    final public function __construct(
        /** @var axis Axis of the question. */
        protected readonly axis $axis,
        /** @var grading_config Grading rules. */
        protected readonly grading_config $config,
        /** @var bool Whether lanes are graded (swimlane mode, or hybrid mode with lanes). */
        protected readonly bool $uselanes,
    ) {
    }

    /**
     * Looks at the whole response before the cards are scored one by one.
     *
     * @param card[] $cards Cards with a target, distractors left out.
     * @param response $response Student response.
     */
    protected function prepare(array $cards, response $response): void {
    }

    /**
     * Scores one placed card with a target.
     *
     * @param card $card Card.
     * @param array $place Placement from the response.
     * @return card_result
     */
    abstract protected function score_card(card $card, array $place): card_result;

    #[\Override]
    public function grade(array $cards, response $response): axis_result {
        $gradable = array_filter($cards, fn(card $card) => !$card->isdistractor && $card->target !== null);
        $this->prepare($gradable, $response);
        $results = [];
        $placeddistractors = 0;
        foreach ($cards as $card) {
            $place = $response->get_placement($card->number);
            if ($card->isdistractor) {
                $placeddistractors += $place ? 1 : 0;
                $results[$card->number] = $place
                    ? new card_result($card->number, card_result::DISTRACTOR_PLACED, 0.0)
                    : new card_result($card->number, card_result::DISTRACTOR_OK, 1.0);
            } else if (isset($gradable[$card->number])) {
                $results[$card->number] = $place ? $this->score_card($card, $place)
                    : new card_result($card->number, card_result::UNPLACED, 0.0);
            }
        }
        return new axis_result($this->mean($gradable, $results), $results, $placeddistractors);
    }

    /**
     * Mean score of the gradable cards, weighted by card weight.
     *
     * @param card[] $cards Gradable cards.
     * @param card_result[] $results Results by card number.
     * @return float
     */
    private function mean(array $cards, array $results): float {
        $weighted = 0.0;
        $totalweight = 0.0;
        $sum = 0.0;
        foreach ($cards as $card) {
            $score = $results[$card->number]->score;
            $weighted += $card->weight * $score;
            $totalweight += $card->weight;
            $sum += $score;
        }
        if ($totalweight > 0) {
            return $weighted / $totalweight;
        }
        return $cards ? $sum / count($cards) : 0.0;
    }

    /**
     * Distance of a placement from the place the card should reach.
     *
     * @param card $card Card with a target.
     * @param array $place Placement.
     * @return array{0: float, 1: ?float} Start delta, and end delta for a period card.
     */
    protected function deltas(card $card, array $place): array {
        // With snapping, a card may not be able to reach its target: measure from the nearest place it can reach.
        $delta = round($place['x'] - $this->axis->grading_target($card->target, $card->tolerance), 6);
        if (!$card->is_duration()) {
            return [$delta, null];
        }
        $end = $place['x2'] ?? $place['x'];
        return [$delta, round($end - $this->axis->grading_target($card->targetend, $card->endtolerance), 6)];
    }

    /**
     * Whether the card sits in its lane, null when lanes are not graded for it.
     *
     * @param card $card Card.
     * @param array $place Placement.
     * @return bool|null
     */
    protected function lane_correct(card $card, array $place): ?bool {
        if (!$this->uselanes || $card->lane === null) {
            return null;
        }
        return ($place['lane'] ?? null) === $card->lane;
    }
}
