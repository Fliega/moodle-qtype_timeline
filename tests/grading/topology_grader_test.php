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

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_timeline\local\card;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\link;
use qtype_timeline\local\response;

/**
 * Tests for the topology grader.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\grading\topology_grader
 * @covers \qtype_timeline\grading\topology_result
 * @covers \qtype_timeline\grading\edge_result
 */
#[CoversClass(topology_grader::class)]
#[CoversClass(topology_result::class)]
#[CoversClass(edge_result::class)]
final class topology_grader_test extends \advanced_testcase {
    /** @var string[] Labels. */
    private const LABELS = ['Activates', 'Inhibits'];

    /**
     * Cards: a chain A to B to C plus a distractor D.
     *
     * @return card[]
     */
    private function cards(): array {
        return [
            1 => new card(1, 1, 'A'),
            2 => new card(2, 2, 'B'),
            3 => new card(3, 3, 'C'),
            4 => new card(4, 4, 'D', isdistractor: true),
        ];
    }

    /**
     * Expected arrows.
     *
     * @return link[]
     */
    private function links(): array {
        return [new link(1, 2, 'Activates'), new link(2, 3, 'Inhibits')];
    }

    /**
     * Response with all four cards placed and the given arrows.
     *
     * @param array $edges Arrows as [from, to, label].
     * @return response
     */
    private function response(array $edges): response {
        $places = [];
        foreach ([1, 2, 3, 4] as $n) {
            $places[$n] = ['x' => 0.2 * $n, 'y' => 0.5];
        }
        return response::from_parts($places, array_map(fn($e) => ['from' => $e[0], 'to' => $e[1], 'label' => $e[2]], $edges));
    }

    /**
     * Precision, recall and F1 in typical situations.
     */
    public function test_scores(): void {
        $this->resetAfterTest();
        $grader = new topology_grader(new grading_config(labelmultiplier: 0.5), self::LABELS);

        $perfect = $grader->grade($this->cards(), $this->links(), $this->response([[1, 2, 0], [2, 3, 1]]));
        $this->assertEqualsWithDelta(1.0, $perfect->score, 1e-9);
        $this->assertSame([], $perfect->missed);

        $wronglabel = $grader->grade($this->cards(), $this->links(), $this->response([[1, 2, 1], [2, 3, 1]]));
        $this->assertSame(edge_result::WRONG_LABEL, $wronglabel->edges[0]->status);
        $this->assertEqualsWithDelta(0.75, $wronglabel->score, 1e-9);

        // One right arrow and one wrong one: P = 0.5, R = 0.5, F1 = 0.5.
        $half = $grader->grade($this->cards(), $this->links(), $this->response([[1, 2, 0], [3, 1, 0]]));
        $this->assertEqualsWithDelta(0.5, $half->score, 1e-9);
        $this->assertCount(1, $half->missed);

        $distractor = $grader->grade($this->cards(), $this->links(), $this->response([[1, 2, 0], [2, 3, 1], [4, 1, 0]]));
        $this->assertSame(edge_result::INCORRECT, $distractor->edges[2]->status);
        $this->assertEqualsWithDelta(0.8, $distractor->score, 1e-9);

        $none = $grader->grade($this->cards(), $this->links(), $this->response([]));
        $this->assertEqualsWithDelta(0.0, $none->score, 1e-9);
    }

    /**
     * Shortcut arrows earn transitive credit only when enabled.
     */
    public function test_transitive(): void {
        $this->resetAfterTest();
        $off = new topology_grader(new grading_config(transitive: false), self::LABELS);
        $result = $off->grade($this->cards(), $this->links(), $this->response([[1, 3, -1]]));
        $this->assertSame(edge_result::INCORRECT, $result->edges[0]->status);
        $this->assertEqualsWithDelta(0.0, $result->score, 1e-9);

        $on = new topology_grader(new grading_config(transitive: true, transitivecredit: 0.5), self::LABELS);
        $result = $on->grade($this->cards(), $this->links(), $this->response([[1, 3, -1]]));
        $this->assertSame(edge_result::TRANSITIVE, $result->edges[0]->status);
        // P = 0.5 / 1, R = (0.5 + 0.5) / 2 = 0.5, F1 = 0.5.
        $this->assertEqualsWithDelta(0.5, $result->score, 1e-9);
    }

    /**
     * No expected arrows: drawing none is right.
     */
    public function test_empty_reference(): void {
        $grader = new topology_grader(new grading_config(), []);
        $this->assertEqualsWithDelta(1.0, $grader->grade($this->cards(), [], $this->response([]))->score, 1e-9);
        $this->assertEqualsWithDelta(0.0, $grader->grade($this->cards(), [], $this->response([[1, 2, -1]]))->score, 1e-9);
    }
}
