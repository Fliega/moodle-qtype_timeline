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
 * Restore handler of the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_timeline\local\card_keys;
use qtype_timeline\local\numbering;
use qtype_timeline\local\orientation;

/**
 * Restores options, swimlanes, cards and arrows of timeline questions.
 *
 * Responses address cards by number, so attempt data needs no recoding.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_timeline_plugin extends restore_qtype_plugin {
    /**
     * Returns the paths handled at question level.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('timeline', $this->get_pathfor('/timeline')),
            new restore_path_element('timeline_lane', $this->get_pathfor('/lanes/lane')),
            new restore_path_element('timeline_node', $this->get_pathfor('/nodes/node')),
            new restore_path_element('timeline_edge', $this->get_pathfor('/edges/edge')),
        ];
    }

    /**
     * Whether the current question was created by this restore, not matched to an existing one.
     *
     * @return bool
     */
    private function is_question_created(): bool {
        return (bool)$this->get_mappingid('question_created', $this->get_old_parentid('question'));
    }

    /**
     * Restores the options row.
     *
     * @param array $data Element data.
     * @return void
     */
    public function process_timeline($data) {
        $this->insert('qtype_timeline_options', (object)$data);
    }

    /**
     * Restores a swimlane.
     *
     * @param array $data Element data.
     * @return void
     */
    public function process_timeline_lane($data) {
        $this->insert('qtype_timeline_lanes', (object)$data);
    }

    /**
     * Restores a card.
     *
     * @param array $data Element data.
     * @return void
     */
    public function process_timeline_node($data) {
        $data = (object)$data;
        $data->laneid = empty($data->laneid) ? null
            : ($this->get_mappingid('qtype_timeline_lanes', $data->laneid) ?: null);
        // Backups made before 2.0.0 have no card keys: key the cards by number, as the upgrade does.
        $data->cardkey = card_keys::clean($data->cardkey ?? '') ?: (string)(int)($data->sortorder ?? 0);
        $this->insert('qtype_timeline_nodes', $data);
    }

    /**
     * Restores an arrow. Arrows whose cards are missing from the backup are left out.
     *
     * @param array $data Element data.
     * @return void
     */
    public function process_timeline_edge($data) {
        $data = (object)$data;
        $data->fromnodeid = $this->get_mappingid('qtype_timeline_nodes', $data->fromnodeid);
        $data->tonodeid = $this->get_mappingid('qtype_timeline_nodes', $data->tonodeid);
        if ($data->fromnodeid && $data->tonodeid) {
            $this->insert('qtype_timeline_edges', $data);
        }
    }

    /**
     * Inserts a row for a created question and records its id mapping.
     *
     * @param string $table Table name, also used as mapping name.
     * @param stdClass $data Row with the old id.
     * @return void
     */
    private function insert(string $table, stdClass $data): void {
        global $DB;
        if (!$this->is_question_created()) {
            return;
        }
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('question');
        $this->set_mapping($table, $oldid, $DB->insert_record($table, $data));
    }

    /**
     * Text fields that may contain encoded links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content(
                'qtype_timeline_options',
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                'qtype_timeline_options'
            ),
            new restore_decode_content('qtype_timeline_nodes', ['content', 'feedback'], 'qtype_timeline_nodes'),
        ];
    }

    /**
     * Rebuilds question data in the shape of get_question_options() for the identity check.
     *
     * No Override attribute: early 4.5 releases do not have this method.
     *
     * @param array $backupdata Question element of the backup.
     * @return stdClass
     */
    public static function convert_backup_to_questiondata(array $backupdata): stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $data = $backupdata['plugin_qtype_timeline_question'] ?? [];
        foreach (['lanes' => 'lane', 'nodes' => 'node', 'edges' => 'edge'] as $group => $element) {
            $questiondata->options->$group = array_map(
                fn($row) => (object)$row,
                $data[$group][$element] ?? []
            );
        }
        // Backups made before 1.1.0 have no orientation, those made before 1.2.0 no card ends,
        // those made before 2.0.0 no card keys.
        $questiondata->options->orientation = orientation::clean($questiondata->options->orientation ?? null);
        foreach ($questiondata->options->nodes as $node) {
            $node->targetend = $node->targetend ?? null;
            $node->endtolerance = $node->endtolerance ?? '0.000000';
            $node->cardkey = card_keys::clean($node->cardkey ?? '') ?: (string)(int)($node->sortorder ?? 0);
        }
        numbering::apply($questiondata->options);
        return $questiondata;
    }

    /**
     * Ids that differ between sites; the position numbers are compared instead.
     *
     * No Override attribute: early 4.5 releases do not have this method.
     *
     * @return string[]
     */
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/lanes/id',
            '/options/lanes/questionid',
            '/options/nodes/id',
            '/options/nodes/questionid',
            '/options/nodes/laneid',
            '/options/edges/id',
            '/options/edges/questionid',
            '/options/edges/fromnodeid',
            '/options/edges/tonodeid',
        ];
    }
}
