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
use qtype_timeline\local\grading_config;
use qtype_timeline\local\link;
use qtype_timeline\local\response;

/**
 * Exact graph match: full credit only for exactly the expected arrows.
 *
 * Every expected arrow must be drawn in the right direction with the right
 * label (where the author set one), and no other arrow may be drawn.
 * Anything else scores 0. Arrow weights, the label multiplier and
 * transitive credit do not apply. Precision and recall are still reported
 * as counts, for the review.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph_exact implements graph_scoring {
    /**
     * Constructor.
     *
     * @param grading_config $config Grading rules.
     * @param string[] $labels Relationship labels offered to students, by index.
     */
    public function __construct(
        /** @var grading_config Grading rules. */
        private readonly grading_config $config,
        /** @var string[] Relationship labels offered to students, by index. */
        private readonly array $labels,
    ) {
    }

    #[\Override]
    public function grade(array $cards, array $links, response $response): topology_result {
        $reference = [];
        foreach ($links as $link) {
            $reference[$link->key()] = $link;
        }
        $studentedges = $response->get_edges();
        $results = [];
        $right = 0;
        foreach ($studentedges as $key => $edge) {
            $result = $this->judge($edge, $reference[$key] ?? null, $cards);
            $right += $result->status === edge_result::CORRECT ? 1 : 0;
            $results[] = $result;
        }
        $missed = array_values(array_diff_key($reference, $studentedges));
        $exact = $right === count($reference) && count($studentedges) === count($reference);
        $precision = $studentedges ? $right / count($studentedges) : ($reference ? 0.0 : 1.0);
        $recall = $reference ? $right / count($reference) : 1.0;
        return new topology_result($exact ? 1.0 : 0.0, $precision, $recall, $results, $missed);
    }

    /**
     * Judges one drawn arrow.
     *
     * @param array $edge Arrow from the response.
     * @param link|null $link Expected arrow in the same direction, null when none is expected.
     * @param card[] $cards Cards keyed by number.
     * @return edge_result
     */
    private function judge(array $edge, ?link $link, array $cards): edge_result {
        $from = $cards[$edge['from']] ?? null;
        $to = $cards[$edge['to']] ?? null;
        if (!$link || !$from || !$to || $from->isdistractor || $to->isdistractor) {
            return new edge_result($edge['from'], $edge['to'], $edge['label'], edge_result::INCORRECT, 0.0);
        }
        $labelok = $link->label === '' || ($this->labels[$edge['label']] ?? null) === $link->label;
        $status = $labelok ? edge_result::CORRECT : edge_result::WRONG_LABEL;
        return new edge_result($edge['from'], $edge['to'], $edge['label'], $status, $labelok ? 1.0 : 0.0);
    }
}
