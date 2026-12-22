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

/**
 * Named lists of arrow labels an author can start from, such as "Activates (+)" and "Inhibits (-)" in biology.
 *
 * Site administrators edit the lists. One preset per line: a name, a colon,
 * then the labels separated by vertical bars.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class label_presets {
    /** @var int Most presets read. */
    public const MAX_PRESETS = 30;

    /**
     * Presets of this site.
     *
     * @return array Labels by preset name.
     */
    public static function all(): array {
        $raw = get_config('qtype_timeline', 'labelpresets');
        if ($raw === false || $raw === null) {
            $raw = get_string('labelpresetsdefault', 'qtype_timeline');
        }
        return self::parse((string)$raw);
    }

    /**
     * Reads presets from text.
     *
     * Lines without a colon or without labels are skipped; a name used twice keeps its first list.
     *
     * @param string $text One preset per line.
     * @return array Labels by preset name.
     */
    public static function parse(string $text): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/type/timeline/questiontype.php');
        $presets = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) < 2) {
                continue;
            }
            $name = \core_text::substr(trim(clean_param($parts[0], PARAM_TEXT)), 0, 100);
            $labels = \qtype_timeline::clean_labels(explode('|', $parts[1]));
            if ($name === '' || !$labels || isset($presets[$name])) {
                continue;
            }
            $presets[$name] = $labels;
            if (count($presets) >= self::MAX_PRESETS) {
                break;
            }
        }
        return $presets;
    }
}
