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
 * Upgrade steps for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion Version installed before this upgrade.
 * @return bool
 */
function xmldb_qtype_timeline_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121500) {
        // First release: an earlier or different build may have left tables with another schema.
        \qtype_timeline\local\schema_reconciler::reconcile();
        upgrade_plugin_savepoint(true, 2026121500, 'qtype', 'timeline');
    }
    if ($oldversion < 2026122101) {
        // Existing questions keep the horizontal axis.
        $table = new xmldb_table('qtype_timeline_options');
        $field = new xmldb_field('orientation', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'horizontal', 'snaptoticks');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122101, 'qtype', 'timeline');
    }
    if ($oldversion < 2026122200) {
        // Existing cards mark single points: no end.
        $table = new xmldb_table('qtype_timeline_nodes');
        $fields = [
            new xmldb_field('targetend', XMLDB_TYPE_NUMBER, '20, 6', null, null, null, null, 'tolerance'),
            new xmldb_field('endtolerance', XMLDB_TYPE_NUMBER, '20, 6', null, XMLDB_NOTNULL, null, '0', 'targetend'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026122200, 'qtype', 'timeline');
    }
    if ($oldversion < 2026122400) {
        // Cards get a stable key; existing cards are keyed by their number.
        $table = new xmldb_table('qtype_timeline_nodes');
        $field = new xmldb_field('cardkey', XMLDB_TYPE_CHAR, '16', null, null, null, null, 'sortorder');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $DB->execute("UPDATE {qtype_timeline_nodes} SET cardkey = " . $DB->sql_cast_to_char('sortorder') .
            " WHERE cardkey IS NULL OR cardkey = ''");
        $field = new xmldb_field('cardkey', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null, 'sortorder');
        $dbman->change_field_notnull($table, $field);
        upgrade_plugin_savepoint(true, 2026122400, 'qtype', 'timeline');
    }
    if ($oldversion < 2026122601) {
        // Answers of "Try again" with "Clear incorrect responses" were saved with escaped quotation marks.
        $answers = $DB->get_recordset_sql(
            "SELECT d.id, d.value
               FROM {question} q
               JOIN {question_attempts} qa ON qa.questionid = q.id
               JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
               JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id AND d.name = :name
              WHERE q.qtype = :qtype AND " . $DB->sql_like('d.value', ':value'),
            ['name' => 'answer', 'qtype' => 'timeline', 'value' => $DB->sql_like_escape('{&quot;') . '%']
        );
        foreach ($answers as $answer) {
            $value = htmlspecialchars_decode($answer->value, ENT_QUOTES | ENT_HTML401);
            $DB->set_field('question_attempt_step_data', 'value', $value, ['id' => $answer->id]);
        }
        $answers->close();
        upgrade_plugin_savepoint(true, 2026122601, 'qtype', 'timeline');
    }
    if ($oldversion < 2027010102) {
        // Until 2.0.4, deleting a question left the files of its cards behind.
        $areas = $DB->get_recordset_sql(
            "SELECT DISTINCT f.contextid, f.filearea, f.itemid
               FROM {files} f
          LEFT JOIN {qtype_timeline_nodes} n ON n.id = f.itemid
              WHERE f.component = :component AND f.filearea IN ('nodecontent', 'nodefeedback') AND n.id IS NULL",
            ['component' => 'qtype_timeline']
        );
        $fs = get_file_storage();
        foreach ($areas as $area) {
            $fs->delete_area_files($area->contextid, 'qtype_timeline', $area->filearea, $area->itemid);
        }
        $areas->close();
        upgrade_plugin_savepoint(true, 2027010102, 'qtype', 'timeline');
    }
    return true;
}
