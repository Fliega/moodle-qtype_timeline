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

namespace qtype_timeline\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_timeline\local\draft;

/**
 * Checks the question on the editing form while the author works on it.
 *
 * Reports unreachable targets, overlapping tolerance windows and cards
 * without arrows. Stores nothing.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_draft extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question bank'),
            'formdata' => new external_value(PARAM_RAW, 'Form fields as a JSON object of name and value'),
        ]);
    }

    /**
     * Checks the draft.
     *
     * @param int $contextid Context of the question bank.
     * @param string $formdata Form fields as JSON.
     * @return array
     */
    public static function execute(int $contextid, string $formdata): array {
        ['contextid' => $contextid, 'formdata' => $formdata] = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'formdata' => $formdata]
        );
        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        draft::require_can_author($context);
        return ['warnings' => draft::from_json($formdata)->checks()];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'warnings' => new external_multiple_structure(new external_single_structure([
                'card' => new external_value(PARAM_INT, 'Card number on the form, 0 when the warning is not about one card'),
                'message' => new external_value(PARAM_RAW, 'Warning, plain text'),
            ])),
        ]);
    }
}
