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

namespace gradingform_benchmarks;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper_trait.php');

use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    gradingform_benchmarks
 * @category   test
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_benchmarks\privacy\provider
 */
final class privacy_test extends \core_privacy\tests\provider_testcase {
    use helper_trait;

    /**
     * Metadata declares the fills table.
     */
    public function test_metadata(): void {
        $collection = privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('gradingform_benchmarks'));
        $this->assertSame('gradingform_benchmarks_fills', $collection->get_collection()[0]->get_name());
    }

    /**
     * A student's ticked benchmarks and remarks are exported, then deleted.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $student, $cm, $assign, $controller] = $this->setup_benchmarks_assignment();
        $this->grade_with_benchmarks($assign, $controller, (int) $student->id, 2);
        $instance = $DB->get_record(
            'grading_instances',
            ['definitionid' => $controller->get_definition()->id, 'status' => \gradingform_instance::INSTANCE_STATUS_ACTIVE],
            '*',
            MUST_EXIST
        );

        $context = \context_module::instance($cm->id);
        privacy\provider::export_gradingform_instance_data($context, (int) $instance->id, ['Test']);
        $data = writer::with_context($context)->get_data(['Test', 'Assignment Benchmarks', $instance->id]);
        $this->assertCount(2, $data->benchmarks);
        $this->assertSame('Element 1', $data->benchmarks[0]->benchmarkgroup);
        $this->assertSame('1.1 First', $data->benchmarks[0]->benchmark);
        $this->assertStringStartsWith('Remark', $data->benchmarks[0]->remark);

        privacy\provider::delete_gradingform_for_instances([(int) $instance->id]);
        $this->assertFalse($DB->record_exists('gradingform_benchmarks_fills', ['instanceid' => $instance->id]));
    }

    /**
     * The rater can export the results they recorded; a rater's delete request keeps the students'
     * records; deleting the whole context removes them.
     */
    public function test_rater_request(): void {
        global $DB;
        $this->resetAfterTest();
        $rater = $this->getDataGenerator()->create_user();
        [$course, $student, $cm, $assign, $controller] = $this->setup_benchmarks_assignment();
        $this->getDataGenerator()->enrol_user($rater->id, $course->id, 'editingteacher');
        $this->setUser($rater);
        $this->grade_with_benchmarks($assign, $controller, (int) $student->id, 3);
        $context = \context_module::instance($cm->id);

        $contextlist = privacy\provider::get_contexts_for_userid((int) $rater->id);
        $this->assertSame([(int) $context->id], array_map('intval', $contextlist->get_contextids()));
        $this->assertCount(0, privacy\provider::get_contexts_for_userid((int) $student->id));

        $userlist = new \core_privacy\local\request\userlist($context, 'gradingform_benchmarks');
        privacy\provider::get_users_in_context($userlist);
        $this->assertSame([(int) $rater->id], array_map('intval', $userlist->get_userids()));

        $approved = new \core_privacy\local\request\approved_contextlist($rater, 'gradingform_benchmarks', [$context->id]);
        privacy\provider::export_user_data($approved);
        $data = writer::with_context($context)->get_data([
            get_string('gradingmethod', 'grading'),
            'Assignment Benchmarks',
            get_string('privacy:raterpath', 'gradingform_benchmarks'),
        ]);
        $this->assertCount(3, $data->benchmarks);
        $this->assertStringStartsWith('Remark', $data->benchmarks[0]->remark);

        $count = fn() => $DB->count_records_sql('SELECT COUNT(1) FROM {gradingform_benchmarks_fills}');
        $before = $count();
        privacy\provider::delete_data_for_user($approved);
        privacy\provider::delete_data_for_users(
            new \core_privacy\local\request\approved_userlist($context, 'gradingform_benchmarks', [$rater->id])
        );
        $this->assertSame($before, $count(), "A rater's request must not delete students' grading records.");

        privacy\provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $count());
    }
}
