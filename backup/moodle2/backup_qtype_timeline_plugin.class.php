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
 * Backup handler of the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds options, swimlanes, cards and arrows to the question element of a backup.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_timeline_plugin extends backup_qtype_plugin {
    /**
     * Returns the question type data attached to the question element.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'timeline');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $options = new backup_nested_element('timeline', ['id'], [
            'timelinemode', 'axistype', 'axismin', 'axismax', 'axisunit', 'tickinterval', 'minortickinterval',
            'snaptoticks', 'orientation', 'shufflecards', 'axisweight', 'causalweight', 'relationtypes', 'gradingconfig',
            'correctfeedback', 'correctfeedbackformat', 'partiallycorrectfeedback', 'partiallycorrectfeedbackformat',
            'incorrectfeedback', 'incorrectfeedbackformat', 'shownumcorrect',
        ]);
        $lanes = new backup_nested_element('lanes');
        $lane = new backup_nested_element('lane', ['id'], ['label', 'colorhex', 'sortorder']);
        $nodes = new backup_nested_element('nodes');
        $node = new backup_nested_element('node', ['id'], [
            'sortorder', 'cardkey', 'title', 'content', 'contentformat', 'isdistractor', 'targetpos', 'tolerance', 'targetend',
            'endtolerance', 'laneid', 'layoutx', 'layouty', 'weight', 'feedback', 'feedbackformat',
        ]);
        $edges = new backup_nested_element('edges');
        $edge = new backup_nested_element('edge', ['id'], [
            'fromnodeid', 'tonodeid', 'relationshiptype', 'weight', 'feedback',
        ]);

        // Restore maps ids in document order: lanes before cards, cards before arrows.
        $wrapper->add_child($options);
        $wrapper->add_child($lanes);
        $lanes->add_child($lane);
        $wrapper->add_child($nodes);
        $nodes->add_child($node);
        $wrapper->add_child($edges);
        $edges->add_child($edge);

        $options->set_source_table('qtype_timeline_options', ['questionid' => backup::VAR_PARENTID]);
        $lane->set_source_table('qtype_timeline_lanes', ['questionid' => backup::VAR_PARENTID], 'sortorder, id');
        $node->set_source_table('qtype_timeline_nodes', ['questionid' => backup::VAR_PARENTID], 'sortorder, id');
        $edge->set_source_table('qtype_timeline_edges', ['questionid' => backup::VAR_PARENTID], 'id');

        return $plugin;
    }

    /**
     * File areas of this question type and the id mapping their item ids use.
     *
     * @return string[] File area => mapping name.
     */
    public static function get_qtype_fileareas() {
        return [
            'nodecontent' => 'qtype_timeline_nodes',
            'nodefeedback' => 'qtype_timeline_nodes',
        ];
    }
}
