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
 * Brings the plugin tables in line with install.xml when an earlier or
 * different build of the same component left other tables behind.
 *
 * A site may already have a qtype_timeline with a lower version and another
 * schema. Moodle then runs upgrade.php instead of install.xml. Any table whose
 * columns differ from install.xml is renamed (data kept) and created again;
 * missing tables are created. Questions whose options are gone afterwards
 * show a notice instead of failing (see qtype_timeline::get_question_options()).
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_reconciler {
    /** @var string Prefix of renamed legacy tables. */
    public const LEGACY_PREFIX = 'qtype_timeline_old_';

    /**
     * Runs the reconciliation.
     *
     * @return string[] Names of the tables that were renamed.
     */
    public static function reconcile(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $path = dirname(__DIR__, 2) . '/db/install.xml';
        $file = new \xmldb_file($path);
        if (!$file->fileExists() || !$file->loadXMLStructure()) {
            throw new \moodle_exception('cannotloadinstallxml', 'qtype_timeline');
        }
        $renamed = [];
        foreach ($file->getStructure()->getTables() as $table) {
            $name = $table->getName();
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($path, $name);
                continue;
            }
            $expected = array_map(fn($field) => $field->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($name, false));
            sort($expected);
            sort($actual);
            if ($expected === $actual) {
                continue;
            }
            $target = self::free_legacy_name(substr($name, strlen('qtype_timeline_')));
            $dbman->rename_table(new \xmldb_table($name), $target);
            $dbman->install_one_table_from_xmldb_file($path, $name);
            $renamed[] = $target;
        }
        return $renamed;
    }

    /**
     * Finds an unused name for a renamed table.
     *
     * @param string $short Table name without the component prefix.
     * @return string
     */
    private static function free_legacy_name(string $short): string {
        global $DB;
        $dbman = $DB->get_manager();
        $base = substr(self::LEGACY_PREFIX . $short, 0, \xmldb_table::NAME_MAX_LENGTH - 3);
        $candidate = $base;
        for ($i = 2; $dbman->table_exists($candidate); $i++) {
            $candidate = $base . '_' . $i;
        }
        return $candidate;
    }

    /**
     * Names of the legacy tables present on this site.
     *
     * @return string[]
     */
    public static function legacy_tables(): array {
        global $DB;
        $tables = [];
        foreach ($DB->get_tables(false) as $table) {
            if (str_starts_with($table, self::LEGACY_PREFIX)) {
                $tables[] = $table;
            }
        }
        return $tables;
    }
}
