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

namespace qtype_timeline\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the timeline question type.
 *
 * Responses are stored by the question engine (core_question), so the only
 * personal data held here are the "defaults for new questions" preferences
 * saved when an author creates a question.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Preferences saved by the editing form. */
    public const PREFERENCES = ['defaultmark', 'penalty', 'timelinemode', 'axistype', 'orientation', 'snaptoticks',
        'shufflecards'];

    /**
     * Describes the stored data.
     *
     * @param collection $collection Collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (self::PREFERENCES as $name) {
            $collection->add_user_preference('qtype_timeline_' . $name, 'privacy:preference:' . $name);
        }
        return $collection;
    }

    /**
     * Exports the user's preferences.
     *
     * @param int $userid User id.
     */
    public static function export_user_preferences(int $userid): void {
        foreach (self::PREFERENCES as $name) {
            $value = get_user_preferences('qtype_timeline_' . $name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference(
                    'qtype_timeline',
                    $name,
                    $value,
                    get_string('privacy:preference:' . $name, 'qtype_timeline')
                );
            }
        }
    }
}
