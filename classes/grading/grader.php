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
use qtype_timeline\local\link;
use qtype_timeline\local\mode;
use qtype_timeline\local\response;

/**
 * Combines axis and topology scores into the final fraction.
 *
 * FinalFraction = clamp(Waxis * AxisScore + Wcausal * TopologyScore
 *                       - placed distractors * distractor penalty, 0, 1)
 *
 * Scale and swimlane modes use the axis score alone, causal mode the
 * topology score alone, hybrid mode both with the author's weights. The
 * axis and topology scores come from the strategies the question chose,
 * see {@see scoring}.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader {
    /**
     * Constructor.
     *
     * @param string $mode Timeline mode.
     * @param axis $axis Axis.
     * @param grading_config $config Grading rules.
     * @param card[] $cards Cards keyed by number.
     * @param link[] $links Expected arrows.
     * @param string[] $labels Relationship labels by index.
     * @param int $numlanes Number of lanes.
     * @param float $axisweight Axis weight in hybrid mode.
     * @param float $causalweight Causal weight in hybrid mode.
     */
    public function __construct(
        /** @var string Timeline mode. */
        private readonly string $mode,
        /** @var axis Axis. */
        private readonly axis $axis,
        /** @var grading_config Grading rules. */
        private readonly grading_config $config,
        /** @var card[] Cards keyed by number. */
        private readonly array $cards,
        /** @var link[] Expected arrows. */
        private readonly array $links,
        /** @var string[] Relationship labels by index. */
        private readonly array $labels,
        /** @var int Number of lanes. */
        private readonly int $numlanes,
        /** @var float Axis weight in hybrid mode. */
        private readonly float $axisweight,
        /** @var float Causal weight in hybrid mode. */
        private readonly float $causalweight,
    ) {
    }

    /**
     * Grades a response.
     *
     * @param response $response Student response.
     * @return grade_result
     */
    public function grade(response $response): grade_result {
        $axisresult = null;
        $topologyresult = null;
        $placeddistractors = 0;

        if (mode::has_axis($this->mode)) {
            $uselanes = mode::has_lanes($this->mode) && $this->numlanes > 0;
            $axisresult = scoring::axis($this->config->axisscoring, $this->axis, $this->config, $uselanes)
                ->grade($this->cards, $response);
            $placeddistractors = $axisresult->placeddistractors;
        } else {
            foreach ($this->cards as $card) {
                if ($card->isdistractor && $response->get_placement($card->number)) {
                    $placeddistractors++;
                }
            }
        }
        if (mode::has_edges($this->mode)) {
            $topologyresult = scoring::graph($this->config->graphscoring, $this->config, $this->labels)
                ->grade($this->cards, $this->links, $response);
        }

        if ($axisresult && $topologyresult) {
            $total = $this->axisweight + $this->causalweight;
            [$wa, $wc] = $total > 0 ? [$this->axisweight / $total, $this->causalweight / $total] : [0.5, 0.5];
            $raw = $wa * $axisresult->score + $wc * $topologyresult->score;
        } else if ($axisresult) {
            $raw = $axisresult->score;
        } else {
            $raw = $topologyresult ? $topologyresult->score : 0.0;
        }
        $penalty = $placeddistractors * $this->config->distractorpenalty;
        $fraction = max(0.0, min(1.0, $raw - $penalty));
        // Round away float noise so a perfect answer is exactly 1.
        $fraction = round($fraction, 7);
        return new grade_result($fraction, $axisresult, $topologyresult, $placeddistractors, $penalty);
    }
}
