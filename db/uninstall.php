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
 * Uninstall cleanup for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Drops tables left over from earlier builds and removes the plugin's user preferences.
 *
 * Core drops the tables from install.xml, the config and the file areas.
 *
 * @return bool
 */
function xmldb_qtype_timeline_uninstall() {
    global $DB;
    $dbman = $DB->get_manager();
    foreach (\qtype_timeline\local\schema_reconciler::legacy_tables() as $name) {
        $table = new xmldb_table($name);
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
    }
    $DB->delete_records_select('user_preferences', $DB->sql_like('name', ':prefix'), ['prefix' => 'qtype_timeline\_%']);
    return true;
}
