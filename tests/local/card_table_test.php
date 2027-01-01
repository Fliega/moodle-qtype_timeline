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
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(card_table::class)]
/**
 * Tests for the card table import.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\card_table
 */
final class card_table_test extends \advanced_testcase {
    /**
     * A table checked against the 1700 to 1900 date axis with yearly ticks.
     *
     * @param string $text Table.
     * @param string $mode Mode.
     * @param array $lanes Lane labels by number.
     * @param int $space Room for cards.
     * @return card_table
     */
    private function read(string $text, string $mode = mode::SCALE, array $lanes = [], int $space = 40): card_table {
        $axis = axis::from_options((object)['timelinemode' => $mode, 'axistype' => 'date', 'axismin' => '1700',
            'axismax' => '1900', 'tickinterval' => '20', 'minortickinterval' => '1', 'snaptoticks' => 1]);
        return (new card_table($mode, mode::has_axis($mode) ? $axis : null, $lanes, $space, 3))->read($text);
    }

    /**
     * Rows without a header follow the documented column order; tabs from a spreadsheet work.
     */
    public function test_positional_tab_separated(): void {
        $table = $this->read("Storming of the Bastille\t1789\t\t1\n"
            . "Congress of Vienna\t1814\t1815\t0\n"
            . "Moon landing\t\t\t\t\tyes\tNot this century");
        $this->assertTrue($table->is_valid());
        $this->assertCount(3, $table->rows);
        $this->assertSame('1789', $table->rows[0]['position']);
        $this->assertSame('1', $table->rows[0]['tolerance']);
        $this->assertSame('1815', $table->rows[1]['end']);
        $this->assertSame(1, $table->rows[2]['distractor']);
        $this->assertSame('Not this century', $table->rows[2]['feedback']);
    }

    /**
     * A header row may reorder the columns and name the end tolerance; quoted cells keep their separators.
     */
    public function test_header_and_quotes(): void {
        $table = $this->read("Position,Title,End,End tolerance,Feedback\n"
            . "1776,\"Declaration, signed\",1777,0,\"Yes, \"\"that\"\" one\"");
        $this->assertTrue($table->is_valid());
        $this->assertSame('Declaration, signed', $table->rows[0]['title']);
        $this->assertSame('0', $table->rows[0]['endtolerance']);
        $this->assertSame('Yes, "that" one', $table->rows[0]['feedback']);
        $this->assertSame(2, $table->rows[0]['line']);
    }

    /**
     * Each row reports its own errors and nothing is valid while one row is wrong.
     *
     * @dataProvider error_provider
     * @param string $row Row.
     * @param string $error String key of the expected error.
     */
    #[DataProvider('error_provider')]
    public function test_row_errors(string $row, string $error): void {
        $table = $this->read("Fine card;1800;;0\n" . $row);
        $this->assertFalse($table->is_valid());
        $this->assertSame([], $table->rows[0]['errors']);
        $expected = preg_quote(preg_replace('/\{\$a(->\w+)?\}/', '@@', get_string($error, 'qtype_timeline')), '/');
        $this->assertMatchesRegularExpression('/^' . str_replace('@@', '.*', $expected) . '$/', $table->rows[1]['errors'][0]);
    }

    /**
     * Rows with errors.
     *
     * @return array
     */
    public static function error_provider(): array {
        return [
            'no title' => [';1800', 'importnotitle'],
            'no position' => ['Card', 'errorinvalidvalue'],
            'not a date' => ['Card;soon', 'errorinvalidvalue'],
            'outside the axis' => ['Card;1950', 'errortargetrange'],
            'bad tolerance' => ['Card;1800;;much', 'errornotnegative'],
            'end before start' => ['Card;1800;1790', 'errorendbeforestart'],
            'end outside' => ['Card;1800;1990', 'errortargetrange'],
            'distractor unclear' => ['Card;1800;;0;;maybe', 'importdistractor'],
        ];
    }

    /**
     * A target between snap positions is reported with the nearest reachable value.
     */
    public function test_unreachable(): void {
        $axis = axis::from_options((object)['axistype' => 'date', 'axismin' => '1700', 'axismax' => '1900',
            'tickinterval' => '20', 'minortickinterval' => '10', 'snaptoticks' => 1]);
        $table = (new card_table(mode::SCALE, $axis, [], 40, 3))->read("Card;1776;;2");
        $this->assertStringContainsString('1780', $table->rows[0]['errors'][0]);
        $table = (new card_table(mode::SCALE, $axis, [], 40, 3))->read("Card;1776;;4");
        $this->assertTrue($table->is_valid());
    }

    /**
     * Lanes are found by number or name, new names add lanes up to the limit.
     */
    public function test_lanes(): void {
        $lanes = [1 => 'Politics', 2 => 'Science', 3 => ''];
        $table = $this->read("A;1800;;0;2\nB;1810;;0;politics\nC;1820;;0;Arts\nD;1830;;0;Arts", mode::SWIMLANE, $lanes);
        $this->assertTrue($table->is_valid());
        $this->assertSame([2, 1, 3, 3], array_column($table->rows, 'lanenumber'));
        $this->assertSame([3 => 'Arts'], $table->newlanes);

        $table = $this->read("A;1800;;0;Sport", mode::SWIMLANE, [1 => 'Politics', 2 => 'Science', 3 => 'Arts']);
        $this->assertStringContainsString('3', $table->rows[0]['errors'][0]);
        $table = $this->read("A;1800;;0;7", mode::HYBRID, [1 => 'Politics']);
        $this->assertSame(get_string('importnolane', 'qtype_timeline', '7'), $table->rows[0]['errors'][0]);
        $table = $this->read("A;1800", mode::SWIMLANE, [1 => 'Politics']);
        $this->assertSame(get_string('errorcardlane', 'qtype_timeline'), $table->rows[0]['errors'][0]);
        $table = $this->read("A;1800;;0;Sport", mode::SCALE);
        $this->assertTrue($table->is_valid());
        $this->assertSame([], $table->newlanes);

        // A "<" in a title or in a new name stays, tags go.
        $table = $this->read("<b>Low</b> if p<0.05;1800;;0;Na<135", mode::SWIMLANE, [1 => 'Politics']);
        $this->assertSame('Low if p<0.05', $table->rows[0]['title']);
        $this->assertSame([2 => 'Na<135'], $table->newlanes);
    }

    /**
     * Causal graphs need titles only; the card limit and the size limits apply.
     */
    public function test_causal_and_limits(): void {
        $table = $this->read("Cause\nEffect;whenever", mode::CAUSAL);
        $this->assertTrue($table->is_valid());

        $table = $this->read("A;1800\nB;1810\nC;1820", mode::SCALE, [], 2);
        $this->assertSame([], $table->rows[1]['errors']);
        $this->assertSame([get_string('importnospace', 'qtype_timeline')], $table->rows[2]['errors']);

        $this->assertSame([get_string('importempty', 'qtype_timeline')], $this->read("\n  \n")->errors);
        $this->assertNotEmpty($this->read(str_repeat("A;1800\n", card_table::MAX_ROWS + 1))->errors);
        $table = (new card_table(mode::SCALE, null, [], 40, 3))->read('A;1800');
        $this->assertSame([get_string('importfixaxis', 'qtype_timeline')], $table->errors);
    }
}
