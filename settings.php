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
 * Admin settings for the timeline question type (site defaults for new questions).
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $modes = [];
    foreach (\qtype_timeline\local\mode::ALL as $mode) {
        $modes[$mode] = new lang_string('mode' . $mode, 'qtype_timeline');
    }
    $fractions = [];
    foreach (range(0, 100, 5) as $percent) {
        $fractions[(string)($percent / 100)] = $percent . '%';
    }

    $settings->add(new admin_setting_heading(
        'qtype_timeline/defaultsheading',
        new lang_string('settingsdefaults', 'qtype_timeline'),
        new lang_string('settingsdefaults_desc', 'qtype_timeline')
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_timeline/defaultmode',
        new lang_string('defaultmode', 'qtype_timeline'),
        new lang_string('defaultmode_desc', 'qtype_timeline'),
        'scale',
        $modes
    ));
    foreach (
        ['lanemultiplier' => '0.5', 'ordercredit' => '0.4', 'labelmultiplier' => '0.5',
            'transitivecredit' => '0.5', 'distractorpenalty' => '0.25'] as $name => $default
    ) {
        $settings->add(new admin_setting_configselect(
            'qtype_timeline/' . $name,
            new lang_string($name, 'qtype_timeline'),
            new lang_string('setting' . $name . '_desc', 'qtype_timeline'),
            $default,
            $fractions
        ));
    }

    $settings->add(new admin_setting_heading(
        'qtype_timeline/limitsheading',
        new lang_string('settingslimits', 'qtype_timeline'),
        new lang_string('settingslimits_desc', 'qtype_timeline')
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_timeline/maxcards',
        new lang_string('maxcards', 'qtype_timeline'),
        new lang_string('maxcards_desc', 'qtype_timeline'),
        40,
        PARAM_INT,
        5
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_timeline/maxlanes',
        new lang_string('maxlanes', 'qtype_timeline'),
        new lang_string('maxlanes_desc', 'qtype_timeline'),
        8,
        PARAM_INT,
        5
    ));

    $settings->add(new admin_setting_heading(
        'qtype_timeline/authoringheading',
        new lang_string('settingsauthoring', 'qtype_timeline'),
        new lang_string('settingsauthoring_desc', 'qtype_timeline')
    ));
    $settings->add(new admin_setting_configtextarea(
        'qtype_timeline/labelpresets',
        new lang_string('labelpresets', 'qtype_timeline'),
        new lang_string('labelpresets_desc', 'qtype_timeline'),
        get_string('labelpresetsdefault', 'qtype_timeline'),
        // Cleaned when it is read. PARAM_TEXT would refuse a label such as "p<0.05".
        PARAM_RAW,
        80,
        6
    ));
}
