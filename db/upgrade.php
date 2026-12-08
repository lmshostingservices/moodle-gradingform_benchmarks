<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * gradingform_benchmarks file.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade steps for gradingform_benchmarks.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_gradingform_benchmarks_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026072300) {
        upgrade_plugin_savepoint(true, 2026072300, 'gradingform', 'benchmarks');
    }
    if ($oldversion < 2026120800) {
        // Table names now start with the plugin name, as Moodle requires.
        // Rename the tables of earlier releases, or create any table that is missing.
        $dbman = $DB->get_manager();
        $renames = [
            'gradingbench_grp' => 'gradingform_benchmarks_grp',
            'gradingbench_items' => 'gradingform_benchmarks_items',
            'gradingbench_fills' => 'gradingform_benchmarks_fills',
        ];
        foreach ($renames as $oldname => $newname) {
            $oldtable = new xmldb_table($oldname);
            $newtable = new xmldb_table($newname);
            if ($dbman->table_exists($newtable)) {
                continue;
            }
            if ($dbman->table_exists($oldtable)) {
                $dbman->rename_table($oldtable, $newname);
            } else {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $newname);
            }
        }
        upgrade_plugin_savepoint(true, 2026120800, 'gradingform', 'benchmarks');
    }

    return true;
}
