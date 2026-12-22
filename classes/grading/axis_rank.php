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

use qtype_timeline\local\card;
use qtype_timeline\local\response;

/**
 * Order only: rank correlation between the placed and the right order.
 *
 * Every pair of cards with different targets is checked: the pair is in
 * order when both cards are placed and the earlier target is placed
 * earlier (Kendall's concordant pairs). A card scores the share of its pairs
 * that are in order, so the axis score is the share of ordered pairs when
 * all weights are equal. Distances, tolerances and lanes do not count.
 * Period cards are ordered by their start.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class axis_rank extends axis_strategy {
    /** @var array<int, float> Share of ordered pairs by card number. */
    private array $shares = [];

    #[\Override]
    protected function prepare(array $cards, response $response): void {
        $this->shares = [];
        $cards = array_values($cards);
        $count = count($cards);
        $ordered = [];
        $pairs = [];
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $good = $this->in_order($cards[$i], $cards[$j], $response);
                if ($good === null) {
                    continue;
                }
                foreach ([$cards[$i]->number, $cards[$j]->number] as $number) {
                    $pairs[$number] = ($pairs[$number] ?? 0) + 1;
                    $ordered[$number] = ($ordered[$number] ?? 0) + ($good ? 1 : 0);
                }
            }
        }
        foreach ($cards as $card) {
            $this->shares[$card->number] = isset($pairs[$card->number]) ? $ordered[$card->number] / $pairs[$card->number] : 1.0;
        }
    }

    /**
     * Whether two cards are placed in the order of their targets.
     *
     * @param card $a First card.
     * @param card $b Second card.
     * @param response $response Response.
     * @return bool|null Null when both targets are the same, so the pair does not count.
     */
    private function in_order(card $a, card $b, response $response): ?bool {
        $targeta = $this->axis->grading_target($a->target, $a->tolerance);
        $targetb = $this->axis->grading_target($b->target, $b->tolerance);
        $expected = $targeta <=> $targetb;
        if ($expected === 0) {
            return null;
        }
        $pa = $response->get_placement($a->number);
        $pb = $response->get_placement($b->number);
        return $pa && $pb && ($pa['x'] <=> $pb['x']) === $expected;
    }

    #[\Override]
    protected function score_card(card $card, array $place): card_result {
        [$delta, $enddelta] = $this->deltas($card, $place);
        $score = $this->shares[$card->number] ?? 0.0;
        $status = $score >= 1.0 ? card_result::CORRECT : ($score > 0 ? card_result::NEAR : card_result::INCORRECT);
        return new card_result($card->number, $status, $score, $delta, null, $enddelta);
    }
}
