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
use qtype_timeline\local\link;
use qtype_timeline\local\response;

/**
 * Response classes for the quiz statistics report.
 *
 * Each card is one part, classed as right, too early, too late, out of order,
 * in the wrong lane or not placed. Each expected arrow is a part of its own
 * (drawn, wrong label, reversed, missing), and one more part tells whether
 * any arrow was drawn that the author did not expect.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class response_classes {
    /** @var string Part for the arrows nobody expected. */
    public const EXTRA_PART = 'extraarrows';

    /** @var array<string, float> Classes of a card on an axis, with a typical fraction. */
    private const AXIS_CARD = ['correct' => 1.0, 'wronglane' => 0.5, 'early' => 0.0, 'late' => 0.0, 'misplaced' => 0.0,
        'unplaced' => 0.0];

    /** @var array<string, float> Classes of a card on a canvas without axis. */
    private const FREE_CARD = ['placed' => 1.0, 'unplaced' => 0.0];

    /** @var array<string, float> Classes of a distractor. */
    private const DISTRACTOR = ['distractorok' => 1.0, 'distractorplaced' => 0.0];

    /** @var array<string, float> Classes of an expected arrow. */
    private const ARROW = ['drawn' => 1.0, 'wronglabel' => 0.5, 'reversed' => 0.0, 'missing' => 0.0];

    /** @var array<string, float> Classes of the part for unexpected arrows. */
    private const EXTRA = ['none' => 1.0, 'some' => 0.0];

    /**
     * Possible classes of a card, with a typical fraction for each.
     *
     * @param card $card Card.
     * @param bool $hasaxis Whether the mode has an axis.
     * @return array<string, float>
     */
    public static function card_classes(card $card, bool $hasaxis): array {
        if ($card->isdistractor) {
            return self::DISTRACTOR;
        }
        return $hasaxis ? self::AXIS_CARD : self::FREE_CARD;
    }

    /**
     * Possible classes of an expected arrow.
     *
     * @return array<string, float>
     */
    public static function arrow_classes(): array {
        return self::ARROW;
    }

    /**
     * Possible classes of the part for unexpected arrows.
     *
     * @return array<string, float>
     */
    public static function extra_classes(): array {
        return self::EXTRA;
    }

    /**
     * Part id of an expected arrow.
     *
     * @param int $index 0-based position of the arrow in the question.
     * @return string
     */
    public static function arrow_part(int $index): string {
        return 'arrow' . ($index + 1);
    }

    /**
     * Class of a card in a graded response.
     *
     * @param card $card Card.
     * @param card_result|null $result Axis result of the card, null without an axis.
     * @param bool $placed Whether the card is on the canvas.
     * @return string
     */
    public static function card_class(card $card, ?card_result $result, bool $placed): string {
        if ($card->isdistractor) {
            return $placed ? 'distractorplaced' : 'distractorok';
        }
        if (!$placed) {
            return 'unplaced';
        }
        if (!$result) {
            return 'placed';
        }
        if ($result->status === card_result::CORRECT) {
            return $result->lanecorrect === false ? 'wronglane' : 'correct';
        }
        return self::direction($card, $result);
    }

    /**
     * Whether a card that missed was placed too early, too late, or near the right place but out of order.
     *
     * A period card is judged by its start, or by its end when the start is within its tolerance.
     *
     * @param card $card Card.
     * @param card_result $result Result with deltas.
     * @return string early, late or misplaced.
     */
    private static function direction(card $card, card_result $result): string {
        $delta = (float)$result->delta;
        if (abs($delta) <= $card->tolerance + axis::EPSILON && $result->enddelta !== null) {
            $delta = abs($result->enddelta) > $card->endtolerance + axis::EPSILON ? $result->enddelta : 0.0;
        } else if (abs($delta) <= $card->tolerance + axis::EPSILON) {
            $delta = 0.0;
        }
        if ($delta < 0) {
            return 'early';
        }
        return $delta > 0 ? 'late' : 'misplaced';
    }

    /**
     * Classes of the expected arrows and of the unexpected ones in a graded response.
     *
     * @param link[] $links Expected arrows.
     * @param topology_result $result Arrow result.
     * @param response $response Response.
     * @return array<string, array{0: string, 1: float}> Class and fraction by part id.
     */
    public static function arrow_parts(array $links, topology_result $result, response $response): array {
        $drawn = [];
        $extra = false;
        foreach ($result->edges as $edge) {
            if (in_array($edge->status, [edge_result::CORRECT, edge_result::WRONG_LABEL], true)) {
                $drawn[$edge->key()] = $edge;
            } else {
                $extra = true;
            }
        }
        $edges = $response->get_edges();
        $parts = [];
        foreach (array_values($links) as $index => $link) {
            $edge = $drawn[$link->key()] ?? null;
            if ($edge) {
                $class = $edge->status === edge_result::CORRECT ? 'drawn' : 'wronglabel';
                $parts[self::arrow_part($index)] = [$class, $edge->credit];
            } else {
                $class = isset($edges[$link->to . '>' . $link->from]) ? 'reversed' : 'missing';
                $parts[self::arrow_part($index)] = [$class, 0.0];
            }
        }
        $parts[self::EXTRA_PART] = $extra ? ['some', 0.0] : ['none', 1.0];
        return $parts;
    }
}
