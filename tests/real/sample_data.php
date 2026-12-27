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

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/timeline/tests/helper.php');

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline_sample_data {
    /**
     * Form data of the questions: every mode, axis type and scoring rule.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $changes = [
            ['scale', 'Scale: tolerance', []],
            ['scale', 'Scale: all or nothing', ['axisscoring' => 'allornothing']],
            ['scale', 'Scale: order only', ['axisscoring' => 'rank']],
            ['scale', 'Scale: shuffled, no snapping', ['shufflecards' => 1, 'snaptoticks' => 0, 'orderfallback' => 1]],
            ['scale', 'Scale: acidity <7 & "neutral"', ['axistype' => 'numeric', 'axismin' => '0', 'axismax' => '14',
                'axisunit' => 'pH', 'tickinterval' => '1', 'minortickinterval' => '0.5', 'falloff' => '2',
                'nodetitle' => ['Lemon juice (pH<7)', 'Water & salt', 'Lauge für "Seife"', '<b>Milk</b> 牛奶'],
                'nodetarget' => ['2.5', '7', '12.5', ''], 'nodetolerance' => ['0.5', '0', '1', '0']]],
            ['swimlane', 'Tracks: tolerance', []],
            ['swimlane', 'Tracks: all or nothing', ['axisscoring' => 'allornothing', 'orientation' => 'vertical']],
            ['schedule', 'Periods: start and end', []],
            ['schedule', 'Periods: overlap', ['intervalscoring' => 'overlap']],
            ['causal', 'Arrows: indirect links count', []],
            ['causal', 'Arrows: exact', ['graphscoring' => 'exact']],
            ['hybrid', 'Axis and arrows', []],
        ];
        $forms = [];
        foreach ($changes as [$which, $name, $values]) {
            $form = qtype_timeline_test_helper::form_data($which);
            foreach (['name' => $name] + $values as $field => $value) {
                $form->$field = $value;
            }
            $forms[] = $form;
        }
        return $forms;
    }

    /**
     * Answer of one kind to a question.
     *
     * @param qtype_timeline_question $question Question of an attempt.
     * @param string $kind One of right, partly, wrong and empty.
     * @return string[]
     */
    public function answer(qtype_timeline_question $question, string $kind): array {
        if ($kind === 'empty') {
            return [];
        }
        $response = $question->get_correct_response();
        if ($kind === 'right') {
            return $response;
        }
        $answer = json_decode($response['answer'], true);
        $numbers = array_keys($answer['p']);
        if ($kind === 'partly') {
            // The last card stays in the bank and the last arrow is not drawn.
            unset($answer['p'][end($numbers)]);
            array_pop($answer['e']);
        } else {
            // The cards change places and the arrows point the other way.
            $places = array_reverse($answer['p']);
            $answer['p'] = array_combine($numbers, $places);
            $answer['e'] = array_map(fn(array $arrow): array => [$arrow[1], $arrow[0], $arrow[2] ?? ''], $answer['e']);
        }
        $answer['p'] = (object)$answer['p'];
        $response['answer'] = json_encode($answer);
        return $response;
    }
}
