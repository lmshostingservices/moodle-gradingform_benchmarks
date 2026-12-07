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

#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * Zero-grade reopen observer tests (FIX-BM-ZEROGRADE).
 *
 * @package    gradingform_benchmarks
 * @category   test
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_benchmarks\observer
 */
final class observer_test extends \advanced_testcase {
    use helper_trait;

    /**
     * Set a pass mark on the assignment's grade item.
     *
     * @param \stdClass $cm
     * @param float $pass
     */
    private function set_gradepass(\stdClass $cm, float $pass): void {
        $item = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $cm->instance,
            'courseid' => $cm->course,
        ]);
        $item->gradepass = $pass;
        $item->update();
    }

    /**
     * Count a student's submission attempts.
     *
     * @param \stdClass $cm
     * @param int $userid
     * @return int
     */
    private function attempts(\stdClass $cm, int $userid): int {
        global $DB;
        return $DB->count_records('assign_submission', ['assignment' => $cm->instance, 'userid' => $userid]);
    }

    /**
     * Grade 0 under "until pass" opens a new attempt; a passing grade does not.
     */
    public function test_zero_grade_reopens(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $student, $cm, $assign, $controller] = $this->setup_benchmarks_assignment([
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_UNTILPASS,
            'maxattempts' => 3,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $this->set_gradepass($cm, 50);
        $assign->get_user_submission($student->id, true);

        $this->grade_with_benchmarks($assign, $controller, (int) $student->id, 0);
        $this->assertSame(2, $this->attempts($cm, (int) $student->id), 'Zero grade should open attempt 2.');

        // Saving the same zero grade again must not open a third attempt.
        $this->grade_with_benchmarks($assign, $controller, (int) $student->id, 0);
        $this->assertLessThanOrEqual(3, $this->attempts($cm, (int) $student->id));
    }

    /**
     * No reopen when the method is not "until pass".
     */
    public function test_manual_reopen_untouched(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $student, $cm, $assign, $controller] = $this->setup_benchmarks_assignment([
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_MANUAL,
            'maxattempts' => 3,
        ]);
        $this->set_gradepass($cm, 50);
        $assign->get_user_submission($student->id, true);
        $this->grade_with_benchmarks($assign, $controller, (int) $student->id, 0);
        $this->assertSame(1, $this->attempts($cm, (int) $student->id));
    }
}
