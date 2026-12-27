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

#[CoversClass(plain_text::class)]
/**
 * Tests of the short texts without markup.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_timeline\local\plain_text
 */
final class plain_text_test extends \advanced_testcase {
    /**
     * Tags are removed, everything else stays.
     *
     * @dataProvider texts_provider
     * @param string $text Typed text.
     * @param string $expected Text to store and to show.
     */
    #[DataProvider('texts_provider')]
    public function test_texts(string $text, string $expected): void {
        $this->assertSame($expected, plain_text::clean($text));
        $this->assertSame($expected, plain_text::format($text));
    }

    /**
     * Texts and what is left of them.
     *
     * @return array[]
     */
    public static function texts_provider(): array {
        return [
            'plain' => ['Größe "A" & B', 'Größe "A" & B'],
            'number after the sign' => ['Only if p<0.05 and n<30', 'Only if p<0.05 and n<30'],
            'letter after the sign' => ['x<y holds', 'x<y holds'],
            'with a space' => ['a < b > c', 'a < b > c'],
            'tags' => ['<b>Good</b>, but p<0.05<script>alert(1)</script>', 'Good, but p<0.05alert(1)'],
            'empty' => ['', ''],
        ];
    }

    /**
     * Texts in several languages keep their tags until they are shown.
     */
    public function test_multilang(): void {
        $text = '<span lang="en" class="multilang">p<0.05</span><span lang="de" class="multilang">p<0,05</span>';
        $this->assertSame($text, plain_text::clean($text));
        $this->resetAfterTest();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        $this->assertSame('p<0.05', plain_text::format($text, ['context' => \context_system::instance()]));
    }
}
