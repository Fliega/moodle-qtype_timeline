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

use question_engine;

/**
 * Finds the files of a card by the number that the browser knows.
 *
 * The ids of the cards follow the order in which the author entered them, which is often the right order. So the addresses
 * of pictures contain the place of the card in the bank of the attempt.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card_files {
    /** @var string[] File areas with one item for each card. */
    private const AREAS = ['nodecontent', 'nodefeedback'];

    /**
     * Replace the place of a card in the arguments of a file address with its id, under which the files are stored.
     *
     * Whether the user may see the file is not decided here, see {@see \qtype_timeline_question::check_file_access()}.
     *
     * @param string $filearea File area.
     * @param string[] $args Question usage, slot, place of the card and path of the file.
     * @return string[] The id is 0 if there is no such card. Unchanged if there is no such attempt.
     */
    public static function resolve(string $filearea, array $args): array {
        global $CFG;
        if (!in_array($filearea, self::AREAS, true) || count($args) < 3 || !ctype_digit($args[0]) || !ctype_digit($args[1])) {
            return $args;
        }
        require_once($CFG->dirroot . '/question/engine/lib.php');
        try {
            $question = question_engine::load_questions_usage_by_activity((int)$args[0])
                ->get_question_attempt((int)$args[1])->get_question();
        } catch (\moodle_exception $e) {
            return $args;
        }
        if ($question instanceof \qtype_timeline_question) {
            $number = array_search((int)$args[2], $question->get_shown_numbers(), true);
            $args[2] = (string)($question->cards[$number]->id ?? 0);
        }
        return $args;
    }
}
