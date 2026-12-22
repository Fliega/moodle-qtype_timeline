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

#[CoversClass(card_keys::class)]
/**
 * Tests for card keys and card number maps.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\card_keys
 */
final class card_keys_test extends \basic_testcase {
    /**
     * Keys are cleaned, duplicates and blanks get fresh keys.
     */
    public function test_assign(): void {
        $this->assertSame('ab12', card_keys::clean(' A-b_12 '));
        $this->assertSame('', card_keys::clean(['x']));
        $this->assertSame(16, strlen(card_keys::clean(str_repeat('a', 40))));
        $keys = card_keys::assign([3 => 'one', 5 => '', 7 => 'ONE', 9 => '2']);
        $this->assertSame([3, 5, 7, 9], array_keys($keys));
        $this->assertSame('one', $keys[3]);
        $this->assertSame('2', $keys[9]);
        $this->assertMatchesRegularExpression('/^k[0-9a-f]{10}$/', $keys[5]);
        $this->assertNotSame($keys[5], $keys[7]);
        $this->assertCount(4, array_unique($keys));
    }

    /**
     * Maps follow keys, compose and know when nothing moved.
     */
    public function test_maps(): void {
        $old = [1 => 'a', 2 => 'b', 3 => 'c'];
        $new = [1 => 'c', 2 => 'a', 3 => 'd'];
        $map = card_keys::map($old, $new);
        $this->assertSame([1 => 2, 3 => 1], $map);
        $this->assertSame([1 => 1, 3 => 2], card_keys::compose($map, [2 => 1, 1 => 2]));
        $this->assertTrue(card_keys::is_identity([1 => 1, 2 => 2], 2, 2));
        $this->assertFalse(card_keys::is_identity([1 => 1], 2, 2));
        $this->assertFalse(card_keys::is_identity([1 => 1, 2 => 2], 2, 3));
        $this->assertSame(card_keys::signature([2 => 'b', 1 => 'a']), card_keys::signature([1 => 'a', 2 => 'b']));
        $this->assertNotSame(card_keys::signature([1 => 'a', 2 => 'b']), card_keys::signature([1 => 'b', 2 => 'a']));
    }
}
