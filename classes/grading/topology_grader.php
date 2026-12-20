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
 * Scores the cause-and-effect arrows against the reference graph.
 *
 * Each student arrow earns credit: the arrow weight for the right direction
 * and label, weight x label multiplier for the right direction with the wrong
 * label, and (optionally) the transitive credit for a shortcut over an
 * expected chain. Precision is the credit over the weight of all student
 * arrows, recall the credit over the weight of all expected arrows, and the
 * topology score their harmonic mean (F1).
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class topology_grader {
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

    /**
     * Grades the arrows of a response.
     *
     * @param card[] $cards Cards keyed by number.
     * @param link[] $links Expected arrows.
     * @param response $response Student response.
     * @return topology_result
     */
    public function grade(array $cards, array $links, response $response): topology_result {
        $reference = [];
        foreach ($links as $link) {
            $reference[$link->key()] = $link;
        }
        $studentedges = $response->get_edges();

        if (!$reference) {
            // Nothing expected: drawing nothing is right, anything drawn is wrong.
            $results = [];
            foreach ($studentedges as $edge) {
                $results[] = new edge_result($edge['from'], $edge['to'], $edge['label'], edge_result::INCORRECT, 0.0);
            }
            return new topology_result($studentedges ? 0.0 : 1.0, $studentedges ? 0.0 : 1.0, 1.0, $results, []);
        }

        $results = [];
        $studentcredit = 0.0;
        $studentweight = 0.0;
        $recallcredit = [];

        foreach ($studentedges as $key => $edge) {
            $from = $cards[$edge['from']] ?? null;
            $to = $cards[$edge['to']] ?? null;
            if (!$from || !$to || $from->isdistractor || $to->isdistractor) {
                $results[] = new edge_result($edge['from'], $edge['to'], $edge['label'], edge_result::INCORRECT, 0.0);
                $studentweight += 1.0;
                continue;
            }
            if (isset($reference[$key])) {
                $link = $reference[$key];
                $labelok = $link->label === '' || ($this->labels[$edge['label']] ?? null) === $link->label;
                $credit = $labelok ? 1.0 : $this->config->labelmultiplier;
                $results[] = new edge_result(
                    $edge['from'],
                    $edge['to'],
                    $edge['label'],
                    $labelok ? edge_result::CORRECT : edge_result::WRONG_LABEL,
                    $credit
                );
                $studentcredit += $credit * $link->weight;
                $studentweight += $link->weight;
                $recallcredit[$key] = max($recallcredit[$key] ?? 0.0, $credit);
                continue;
            }
            $path = $this->config->transitive ? $this->shortest_path($reference, $edge['from'], $edge['to']) : null;
            if ($path) {
                $credit = $this->config->transitivecredit;
                $results[] = new edge_result($edge['from'], $edge['to'], $edge['label'], edge_result::TRANSITIVE, $credit);
                $studentcredit += $credit;
                $studentweight += 1.0;
                foreach ($path as $pathkey) {
                    $recallcredit[$pathkey] = max($recallcredit[$pathkey] ?? 0.0, $credit);
                }
                continue;
            }
            $results[] = new edge_result($edge['from'], $edge['to'], $edge['label'], edge_result::INCORRECT, 0.0);
            $studentweight += 1.0;
        }

        $refweight = 0.0;
        $refcredit = 0.0;
        $missed = [];
        foreach ($reference as $key => $link) {
            $refweight += $link->weight;
            $refcredit += ($recallcredit[$key] ?? 0.0) * $link->weight;
            if (!isset($studentedges[$key])) {
                $missed[] = $link;
            }
        }

        $precision = $studentweight > 0 ? $studentcredit / $studentweight : 0.0;
        $recall = $refweight > 0 ? $refcredit / $refweight : 0.0;
        $f1 = ($precision + $recall) > 0 ? 2 * $precision * $recall / ($precision + $recall) : 0.0;
        return new topology_result($f1, $precision, $recall, $results, $missed);
    }

    /**
     * Shortest chain of expected arrows from one card to another, at least two arrows long.
     *
     * @param link[] $reference Expected arrows keyed by "from>to".
     * @param int $from Start card.
     * @param int $to End card.
     * @return string[]|null Keys of the arrows on the chain, null when there is none.
     */
    private function shortest_path(array $reference, int $from, int $to): ?array {
        $adjacent = [];
        foreach ($reference as $key => $link) {
            $adjacent[$link->from][] = [$link->to, $key];
        }
        // Breadth-first search; the reference graph is a small DAG.
        $queue = [[$from, []]];
        $seen = [$from => true];
        while ($queue) {
            [$node, $path] = array_shift($queue);
            foreach ($adjacent[$node] ?? [] as [$next, $key]) {
                $newpath = array_merge($path, [$key]);
                if ($next === $to) {
                    if (count($newpath) >= 2) {
                        return $newpath;
                    }
                    continue;
                }
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = [$next, $newpath];
                }
            }
        }
        return null;
    }
}
