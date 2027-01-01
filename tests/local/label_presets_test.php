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

#[CoversClass(label_presets::class)]
/**
 * Tests for the arrow label presets.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\label_presets
 */
final class label_presets_test extends \advanced_testcase {
    /**
     * The site list is read from the setting, with the shipped presets as default.
     */
    public function test_presets(): void {
        $this->resetAfterTest();
        $this->assertSame(['Activates (+)', 'Inhibits (-)', 'Produces', 'Requires'], label_presets::all()['Biology']);
        $this->assertCount(4, label_presets::all());

        set_config('labelpresets', "Logic : Implies | Contradicts | Implies\nbroken line\nEmpty:\nLogic: Other", 'qtype_timeline');
        $this->assertSame(['Logic' => ['Implies', 'Contradicts']], label_presets::all());

        set_config('labelpresets', 'If p<0.05: <i>n</i><30 | x<y', 'qtype_timeline');
        $this->assertSame(['If p<0.05' => ['n<30', 'x<y']], label_presets::all());

        set_config('labelpresets', '', 'qtype_timeline');
        $this->assertSame([], label_presets::all());
    }
}
