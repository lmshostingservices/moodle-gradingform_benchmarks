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
 * Privacy Subsystem implementation for gradingform_benchmarks.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradingform_benchmarks\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for gradingform_benchmarks_fills: the benchmarks marked as achieved and the remarks written.
 *
 * The data has two people in it:
 * - The graded user (student). Their data is exported and deleted through the activity, which calls
 *   export_gradingform_instance_data() / delete_gradingform_for_instances() (gradingform_provider_v2).
 * - The rater (assessor) who wrote the remarks. Core grading exports a rater's grading instances
 *   but not the method's own records, so this plugin exports the remarks a rater wrote
 *   (export_user_data). As in core grading and assignment feedback, a rater's request to delete
 *   their data does not delete the grading records of the students they assessed; when a whole
 *   context is deleted, all records in it are deleted.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_grading\privacy\gradingform_provider_v2,
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('gradingform_benchmarks_fills', [
            'instanceid' => 'privacy:metadata:instanceid',
            'groupid' => 'privacy:metadata:groupid',
            'itemid' => 'privacy:metadata:itemid',
            'checked' => 'privacy:metadata:checked',
            'remark' => 'privacy:metadata:remark',
        ], 'privacy:metadata:fillssummary');
        $collection->add_external_location_link('lmslabs', [
            'siteid' => 'privacy:metadata:lmslabs:siteid',
        ], 'privacy:metadata:lmslabs');
        $collection->add_external_location_link('tga', [
            'unitcode' => 'privacy:metadata:tga:unitcode',
        ], 'privacy:metadata:tga');
        return $collection;
    }

    /**
     * Export the benchmarks result recorded in one grading instance.
     *
     * @param \context $context Context for the export writer.
     * @param int $instanceid Grading instance id.
     * @param array $subcontext Path to export to.
     */
    public static function export_gradingform_instance_data(\context $context, int $instanceid, array $subcontext) {
        global $DB;
        $sql = "SELECT f.id, g.description AS benchmarkgroup, i.definition AS benchmark, i.score,
                       f.checked, f.remark
                  FROM {gradingform_benchmarks_fills} f
                  JOIN {gradingform_benchmarks_grp} g ON g.id = f.groupid
             LEFT JOIN {gradingform_benchmarks_items} i ON i.id = f.itemid
                 WHERE f.instanceid = :instanceid
              ORDER BY g.sortorder, i.sortorder";
        $records = $DB->get_records_sql($sql, ['instanceid' => $instanceid]);
        if (!$records) {
            return;
        }
        $data = [];
        foreach ($records as $r) {
            $data[] = (object) [
                'benchmarkgroup' => format_string($r->benchmarkgroup, true, ['context' => $context]),
                'benchmark' => $r->benchmark === null ? '' : format_string($r->benchmark, true, ['context' => $context]),
                'score' => $r->score === null ? null : (float) $r->score,
                'achieved' => \core_privacy\local\request\transform::yesno(!empty($r->checked)),
                'remark' => (string) $r->remark,
            ];
        }
        $subcontext = array_merge($subcontext, [get_string('pluginname', 'gradingform_benchmarks'), $instanceid]);
        \core_privacy\local\request\writer::with_context($context)->export_data($subcontext, (object) ['benchmarks' => $data]);
    }

    /**
     * Delete the benchmarks results for the given grading instances.
     *
     * @param array $instanceids Grading instance ids.
     */
    public static function delete_gradingform_for_instances(array $instanceids) {
        global $DB;
        if ($instanceids) {
            $DB->delete_records_list('gradingform_benchmarks_fills', 'instanceid', $instanceids);
        }
    }

    /**
     * SQL fragment joining fills to their grading instance, definition, area and module context.
     *
     * @return string
     */
    private static function fills_sql(): string {
        return "FROM {gradingform_benchmarks_fills} f
                JOIN {grading_instances} gi ON gi.id = f.instanceid
                JOIN {grading_definitions} gd ON gd.id = gi.definitionid
                JOIN {grading_areas} ga ON ga.id = gd.areaid
                JOIN {context} ctx ON ctx.id = ga.contextid AND ctx.contextlevel = :contextlevel";
    }

    /**
     * Contexts where the user wrote benchmarks results as a rater.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id " . self::fills_sql() . " WHERE gi.raterid = :raterid",
            ['contextlevel' => CONTEXT_MODULE, 'raterid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Raters with benchmarks results in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $userlist->add_from_sql(
            'raterid',
            "SELECT gi.raterid " . self::fills_sql() . " WHERE ctx.id = :contextid",
            ['contextlevel' => CONTEXT_MODULE, 'contextid' => $context->id]
        );
    }

    /**
     * Export the benchmarks results and remarks the user wrote as a rater.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_MODULE) {
                continue;
            }
            $records = $DB->get_records_sql(
                "SELECT f.id, f.instanceid, gi.timemodified, g.description AS benchmarkgroup,
                        i.definition AS benchmark, f.checked, f.remark
                   " . self::fills_sql() . "
                   JOIN {gradingform_benchmarks_grp} g ON g.id = f.groupid
              LEFT JOIN {gradingform_benchmarks_items} i ON i.id = f.itemid
                  WHERE ctx.id = :contextid AND gi.raterid = :raterid
               ORDER BY f.instanceid, g.sortorder, i.sortorder",
                ['contextlevel' => CONTEXT_MODULE, 'contextid' => $context->id, 'raterid' => $userid]
            );
            if (!$records) {
                continue;
            }
            $data = [];
            foreach ($records as $r) {
                $data[] = (object) [
                    'gradinginstance' => (int) $r->instanceid,
                    'timemodified' => transform::datetime($r->timemodified),
                    'benchmarkgroup' => format_string($r->benchmarkgroup, true, ['context' => $context]),
                    'benchmark' => $r->benchmark === null ? '' : format_string($r->benchmark, true, ['context' => $context]),
                    'achieved' => transform::yesno(!empty($r->checked)),
                    'remark' => (string) $r->remark,
                ];
            }
            $path = [
                get_string('gradingmethod', 'grading'),
                get_string('pluginname', 'gradingform_benchmarks'),
                get_string('privacy:raterpath', 'gradingform_benchmarks'),
            ];
            writer::with_context($context)->export_data($path, (object) ['benchmarks' => $data]);
        }
    }

    /**
     * Delete all benchmarks results in a module context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $instanceids = $DB->get_fieldset_sql(
            "SELECT DISTINCT f.instanceid " . self::fills_sql() . " WHERE ctx.id = :contextid",
            ['contextlevel' => CONTEXT_MODULE, 'contextid' => $context->id]
        );
        self::delete_gradingform_for_instances(array_map('intval', $instanceids));
    }

    /**
     * A rater's request: the students' grading records they wrote are kept (see class comment).
     *
     * Students' own requests are handled by delete_gradingform_for_instances(), called by the activity.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        // Intentionally nothing: deleting these would remove other users' (students') grades and feedback.
    }

    /**
     * Raters' requests in one context: the students' grading records are kept (see class comment).
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        // Intentionally nothing: deleting these would remove other users' (students') grades and feedback.
    }
}
