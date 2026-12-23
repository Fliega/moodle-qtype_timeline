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

use qtype_timeline\grading\card_result;

/**
 * Data for the review overlay of the canvas: statuses, ghost targets, deltas, missed arrows and feedback.
 *
 * Used by the renderer on the review page and by the "try it" view of the editing form.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review_data {
    /**
     * Builds the overlay data.
     *
     * @param \qtype_timeline_question $question Question.
     * @param response $response Response.
     * @param array $show What to show: correctness, rightanswer and feedback, each a bool.
     * @param callable $cardfeedback Plain text feedback of a card: fn(card): string.
     * @param callable $format Formats a label or arrow feedback for display: fn(string): string.
     * @return array
     */
    public static function build(
        \qtype_timeline_question $question,
        response $response,
        array $show,
        callable $cardfeedback,
        callable $format
    ): array {
        $result = $question->grade_response_object($response);
        $review = ['cards' => new \stdClass(), 'edges' => new \stdClass(), 'missed' => []];
        $cards = [];
        foreach ($question->cards as $number => $card) {
            $info = [];
            $cardresult = $result->axis?->cards[$number] ?? null;
            $placed = (bool)$response->get_placement($number);
            $status = $cardresult?->status ?? ($card->isdistractor
                ? ($placed ? card_result::DISTRACTOR_PLACED : card_result::DISTRACTOR_OK)
                : ($placed ? 'placed' : card_result::UNPLACED));
            if ($show['correctness']) {
                $info['status'] = $status;
                $info['lanecorrect'] = $cardresult?->lanecorrect;
                $info['statustext'] = self::status_text($status, $cardresult);
            }
            if ($show['rightanswer'] && $question->axis->has_axis() && !$card->isdistractor && $card->target !== null) {
                $info['target'] = $question->axis->grading_target($card->target, $card->tolerance);
                if ($card->is_duration()) {
                    $info['targetend'] = $question->axis->grading_target($card->targetend, $card->endtolerance);
                }
                $info['targetlane'] = mode::has_lanes($question->timelinemode) && $question->lanes ? ($card->lane ?? 1) : null;
                if ($status !== card_result::CORRECT) {
                    $info['deltatext'] = self::delta_text($question, $cardresult);
                }
            }
            if ($show['feedback'] && $card->feedback !== '') {
                $info['feedback'] = $cardfeedback($card);
            }
            if ($info) {
                $cards[$number] = $info;
            }
        }
        $review['cards'] = (object)$cards;

        if ($result->topology) {
            $links = [];
            foreach ($question->links as $link) {
                $links[$link->key()] = $link;
            }
            $edges = [];
            foreach ($result->topology->edges as $edge) {
                $info = [];
                if ($show['correctness']) {
                    $info['status'] = $edge->status;
                    $info['statustext'] = get_string('edgestatus' . $edge->status, 'qtype_timeline');
                }
                if ($show['feedback'] && isset($links[$edge->key()]) && $links[$edge->key()]->feedback !== '') {
                    $info['feedback'] = $format($links[$edge->key()]->feedback);
                }
                $edges[$edge->key()] = $info;
            }
            $review['edges'] = (object)$edges;
            if ($show['rightanswer']) {
                foreach ($result->topology->missed as $link) {
                    $review['missed'][] = [
                        'from' => $link->from,
                        'to' => $link->to,
                        'label' => $format($link->label),
                        'feedback' => $show['feedback'] ? $format($link->feedback) : '',
                    ];
                }
            }
        }
        return $review;
    }

    /**
     * The overlay data with other card numbers.
     *
     * @param array $review Data from {@see self::build()}.
     * @param int[] $numbers New card number by card number.
     * @return array
     */
    public static function renumber(array $review, array $numbers): array {
        $cards = [];
        foreach ((array)$review['cards'] as $number => $info) {
            $cards[$numbers[$number]] = $info;
        }
        ksort($cards);
        $edges = [];
        foreach ((array)$review['edges'] as $key => $info) {
            [$from, $to] = explode('>', (string)$key);
            $edges[$numbers[$from] . '>' . $numbers[$to]] = $info;
        }
        ksort($edges, SORT_NATURAL);
        $missed = array_map(
            fn(array $edge): array => ['from' => $numbers[$edge['from']], 'to' => $numbers[$edge['to']]] + $edge,
            $review['missed']
        );
        return ['cards' => (object)$cards, 'edges' => (object)$edges, 'missed' => $missed] + $review;
    }

    /**
     * Human-readable status of a card.
     *
     * @param string $status Status code.
     * @param card_result|null $result Card result.
     * @return string
     */
    public static function status_text(string $status, ?card_result $result): string {
        $text = get_string('status' . $status, 'qtype_timeline');
        if ($result && $result->lanecorrect === false) {
            $text .= ' · ' . get_string('statuswronglane', 'qtype_timeline');
        }
        return $text;
    }

    /**
     * How far a misplaced card is off: one delta, or the deltas of the start and the end of a period.
     *
     * @param \qtype_timeline_question $question Question.
     * @param card_result|null $result Card result.
     * @return string Empty when there is nothing to say.
     */
    public static function delta_text(\qtype_timeline_question $question, ?card_result $result): string {
        if (!$result || $result->delta === null) {
            return '';
        }
        $axis = $question->axis;
        if ($result->enddelta === null) {
            return get_string('offby', 'qtype_timeline', $axis->format_delta($result->delta));
        }
        $text = fn(float $delta): string => abs($delta) < axis::EPSILON
            ? get_string('ontarget', 'qtype_timeline') : $axis->format_delta($delta);
        return get_string('offbyperiod', 'qtype_timeline', ['start' => $text($result->delta), 'end' => $text($result->enddelta)]);
    }
}
