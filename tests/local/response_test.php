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

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(response::class)]
/**
 * Tests for response parsing.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\response
 */
final class response_test extends \advanced_testcase {
    /**
     * Axis used by the tests.
     *
     * @return axis
     */
    private function axis(): axis {
        return new axis('numeric', 0, 100, 10, 1, '', true);
    }

    /**
     * Invalid input is dropped, valid input is clamped and snapped.
     */
    public function test_parse_sanitises(): void {
        $json = json_encode([
            'p' => ['1' => ['x' => 12.4, 'l' => 9], '2' => ['x' => 'abc'], '7' => ['x' => 5], '3' => ['x' => 250]],
            'e' => [[1, 3, 1], [1, 1, 0], [1, 2, 0], [3, 1, 99], 'junk'],
        ]);
        $response = response::parse($json, 4, 2, $this->axis(), 2, true);
        $this->assertSame([1, 3], array_keys($response->get_placements()));
        $this->assertEquals(12.0, $response->get_placement(1)['x']);
        $this->assertSame(2, $response->get_placement(1)['lane']);
        $this->assertEquals(100.0, $response->get_placement(3)['x']);
        $this->assertSame(['1>3', '3>1'], array_keys($response->get_edges()));
        $this->assertSame(-1, $response->get_edges()['3>1']['label']);
    }

    /**
     * Canonical JSON round trip and edge cases.
     */
    public function test_json_round_trip(): void {
        $response = response::from_parts([2 => ['x' => 30.0], 1 => ['x' => 10.0]], [['from' => 1, 'to' => 2, 'label' => 0]]);
        $json = $response->to_json();
        $this->assertSame('{"p":{"1":{"x":10.0},"2":{"x":30.0}},"e":[[1,2,0]]}', $json);
        $again = response::parse($json, 2, 0, $this->axis(), 1, true);
        $this->assertSame($json, $again->to_json());
        $this->assertTrue(response::parse('', 2, 0, $this->axis(), 0, true)->is_empty());
        $this->assertTrue(response::parse('{bad', 2, 0, $this->axis(), 0, true)->is_empty());
        $this->assertTrue(response::parse(str_repeat('x', response::MAX_LENGTH + 1), 2, 0, $this->axis(), 0, true)->is_empty());
        // Edges are ignored when the mode has none.
        $this->assertSame([], response::parse($json, 2, 0, $this->axis(), 1, false)->get_edges());
        // Filtering keeps arrows only between kept cards.
        $this->assertSame('{"p":{"1":{"x":10.0}},"e":[]}', $response->filtered([1], ['1>2'])->to_json());
    }

    /**
     * Periods keep an end in order and on the axis; other cards drop it, and old responses without one stay valid.
     */
    public function test_periods(): void {
        $json = json_encode(['p' => [
            '1' => ['x' => 40, 'x2' => 20.4],
            '2' => ['x' => 10, 'x2' => 30],
            '3' => ['x' => 50],
            '4' => ['x' => 90, 'x2' => 'late'],
        ]]);
        $response = response::parse($json, 4, 0, $this->axis(), 0, false, [1, 3, 4]);
        $this->assertEquals([20.0, 40.0], [$response->get_placement(1)['x'], $response->get_placement(1)['x2']]);
        $this->assertNull($response->get_placement(2)['x2']);
        $this->assertEquals(50.0, $response->get_placement(3)['x2']);
        $this->assertEquals(90.0, $response->get_placement(4)['x2']);
        $json = '{"p":{"1":{"x":20.0,"x2":40.0},"2":{"x":10.0},"3":{"x":50.0,"x2":50.0},"4":{"x":90.0,"x2":90.0}},"e":[]}';
        $this->assertSame($json, $response->to_json());
        $this->assertSame($json, response::parse($json, 4, 0, $this->axis(), 0, false, [1, 3, 4])->to_json());
    }

    /**
     * Free canvas positions are kept between 0 and 1.
     */
    public function test_free_canvas(): void {
        $axis = new axis('none', 0, 1, 1, 0, '', false);
        $response = response::parse('{"p":{"1":{"x":1.4,"y":-2},"2":{"x":0.25}}}', 2, 0, $axis, 0, true);
        $this->assertEquals(['x' => 1.0, 'y' => 0.0, 'lane' => null, 'x2' => null], $response->get_placement(1));
        $this->assertEquals(0.5, $response->get_placement(2)['y']);
    }
}
