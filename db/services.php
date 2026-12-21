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
 * Web service functions of the timeline question type, used by the visual editor on the editing form.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_timeline_check_draft' => [
        'classname' => \qtype_timeline\external\check_draft::class,
        'description' => 'Checks the question on the editing form for problems worth a look. Stores nothing.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editall, moodle/question:editmine',
    ],
    'qtype_timeline_try_draft' => [
        'classname' => \qtype_timeline\external\try_draft::class,
        'description' => 'Grades an answer to the question on the editing form. Stores nothing.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editall, moodle/question:editmine',
    ],
];
