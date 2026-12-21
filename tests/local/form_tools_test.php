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

#[CoversClass(form_tools::class)]
/**
 * Tests for the authoring tools of the editing form.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_timeline\local\form_tools
 */
final class form_tools_test extends \advanced_testcase {
    /**
     * Loads the test helper.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');
    }

    /**
     * Runs a tool on a sample as the form submitted it.
     *
     * @param string $which Sample name.
     * @param string $button Button.
     * @param array $fields Extra fields.
     * @return form_tools
     */
    private function run_tool(string $which, string $button, array $fields = []): form_tools {
        $data = array_merge((array)\qtype_timeline_test_helper::form_data($which), $fields);
        return (new form_tools($data, 40, 8))->run($button);
    }

    /**
     * Checking shows a preview and changes nothing; adding appends the cards after the last card.
     */
    public function test_import(): void {
        $tools = $this->run_tool('swimlane', 'importcheck', ['importtable' => "Sputnik;1957;;0;Science\nBeatlemania;1963;;1;Pop"]);
        $this->assertSame([], $tools->changes);
        $this->assertTrue($tools->table->is_valid());
        $this->assertSame('info', $tools->messages[0]['type']);

        $tools = $this->run_tool('swimlane', 'importadd', ['importtable' => "Sputnik;1957;;0;Science\nBeatlemania;1963;;1;Pop"]);
        $this->assertNull($tools->table);
        $this->assertSame([4 => 'Sputnik', 5 => 'Beatlemania'], $tools->changes['nodetitle']);
        $this->assertSame([4 => 2, 5 => 4], $tools->changes['nodelane']);
        $this->assertSame([3 => 'Pop'], $tools->changes['lanelabel']);
        $this->assertSame(['numcards' => 6, 'numlanes' => 4], $tools->rows);
        $this->assertSame('', $tools->changes['importtable']);

        $tools = $this->run_tool('scale', 'importadd', ['importtable' => "Fine;1800\nBroken;3000"]);
        $this->assertSame([], $tools->changes);
        $this->assertSame('error', $tools->messages[0]['type']);
        $this->assertFalse($tools->table->is_valid());
    }

    /**
     * A starter replaces cards, lanes and arrows and keeps a name the author wrote.
     */
    public function test_starter(): void {
        $tools = $this->run_tool('causal', 'applystarter', ['starter' => 'project', 'name' => 'My plan']);
        $this->assertArrayNotHasKey('name', $tools->changes);
        $this->assertSame('swimlane', $tools->changes['timelinemode']);
        $this->assertSame(['Design', 'Build', 'Test'], $tools->changes['lanelabel']);
        $this->assertCount(6, array_filter($tools->changes['nodetitle']));
        $this->assertSame(['numcards' => 6, 'numlanes' => 3, 'numedges' => 0], $tools->rows);
        // The three arrows of the causal sample are cleared.
        $this->assertSame([0, 0, 0], $tools->changes['edgefrom']);

        $tools = $this->run_tool('scale', 'applystarter', ['starter' => 'nonsense']);
        $this->assertSame([], $tools->changes);
    }

    /**
     * Every starter is a valid question that saves and grades its right answer to full marks.
     */
    public function test_starters_save_and_grade(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        foreach (starter::names() as $name) {
            $fields = starter::form_fields($name);
            unset($fields['name'], $fields['questiontext']);
            $saved = $generator->create_question('timeline', 'scale', ['category' => $category->id] + $fields);
            $question = \question_bank::load_question($saved->id);
            $this->assertCount(count($fields['nodetitle']), $question->cards, $name);
            $this->assertSame($fields['timelinemode'], $question->timelinemode, $name);
            [$fraction] = $question->grade_response($question->get_correct_response());
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-9, $name);
        }
    }

    /**
     * A preset replaces the label list.
     */
    public function test_preset(): void {
        $this->resetAfterTest();
        $tools = $this->run_tool('causal', 'applypreset', ['labelpreset' => 'Law']);
        $this->assertSame("Direct cause\nContributing factor\nIntervening act\nBreaks the chain", $tools->changes['relationtypes']);
        $this->assertSame('error', $this->run_tool('causal', 'applypreset', ['labelpreset' => 'Astrology'])->messages[0]['type']);
    }

    /**
     * Bulk edit changes only the selected cards and only the values given.
     */
    public function test_bulk(): void {
        $tools = $this->run_tool('swimlane', 'bulkapply', ['bulkcards' => [1, 3, 9], 'bulktolerance' => '2', 'bulklane' => 3,
            'bulkweight' => '']);
        $this->assertSame([0 => '2', 2 => '2'], $tools->changes['nodetolerance']);
        $this->assertSame([0 => 3, 2 => 3], $tools->changes['nodelane']);
        $this->assertArrayNotHasKey('nodeweight', $tools->changes);

        $errors = [
            [['bulkcards' => []], 'bulknocards'],
            [['bulkcards' => [1], 'bulklane' => -1], 'bulknothing'],
            [['bulkcards' => [1], 'bulktolerance' => 'x'], 'errornotnegative'],
            [['bulkcards' => [1], 'bulklane' => 5], 'errorcardlane'],
            [['bulkcards' => [1], 'bulkweight' => '-1'], 'errornotnegative'],
        ];
        foreach ($errors as [$fields, $error]) {
            $tools = $this->run_tool('swimlane', 'bulkapply', $fields);
            $this->assertSame([], $tools->changes);
            $this->assertSame(get_string($error, 'qtype_timeline'), $tools->messages[0]['text']);
        }
    }

    /**
     * Sorting orders cards by target, keeps the arrows on their cards and puts distractors last.
     */
    public function test_sort(): void {
        $tools = $this->run_tool('hybrid', 'sortcards', ['nodetarget' => ['25', '10', '18', '1']]);
        $this->assertSame(['Vaccination starts', 'Market closure', 'Peak of cases', 'Index case'], $tools->changes['nodetitle']);
        // The arrows 1>3, 2>3, 3>4 pointed at the old rows; old cards 1, 2, 3, 4 are now 4, 2, 3, 1.
        $this->assertSame([4, 2, 3], $tools->changes['edgefrom']);
        $this->assertSame([3, 3, 1], $tools->changes['edgeto']);
        $this->assertSame('success', $tools->messages[0]['type']);

        $tools = $this->run_tool('scale', 'sortcards', ['nodedistractor' => [1, 0, 0, 0]]);
        $this->assertSame('Declaration of Independence', $tools->changes['nodetitle'][2]);
        $this->assertSame('info', $this->run_tool('scale', 'sortcards')->messages[0]['type']);
    }
}
