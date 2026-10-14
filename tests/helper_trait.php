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

global $CFG;
require_once($CFG->dirroot . '/grade/grading/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Shared set-up for 1.2.40 tests: an assignment graded with a two-group Benchmarks form.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait helper_trait {
    /**
     * Create course, student and an assignment using a ready Benchmarks form (2 groups x 2 items).
     *
     * @param array $assignoptions Extra assignment settings.
     * @return array [course, student, cm, assign, controller]
     */
    protected function setup_benchmarks_assignment(array $assignoptions = []): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $record = $gen->create_module('assign', array_merge(['course' => $course->id], $assignoptions));
        $cm = get_coursemodule_from_id('assign', $record->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        $manager->set_active_method('benchmarks');
        $controller = $manager->get_controller('benchmarks');
        $definition = (object) [
            'name' => 'Test benchmarks',
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'status' => \gradingform_controller::DEFINITION_STATUS_READY,
            'checklist' => ['groups' => [
                'NEWID1' => ['description' => 'Element 1', 'sortorder' => 1, 'items' => [
                    'NEWID2' => ['definition' => '1.1 First', 'score' => 1, 'sortorder' => 1],
                    'NEWID3' => ['definition' => '1.2 Second', 'score' => 1, 'sortorder' => 2],
                ]],
                'NEWID4' => ['description' => 'Element 2', 'sortorder' => 2, 'items' => [
                    'NEWID5' => ['definition' => '2.1 Third', 'score' => 1, 'sortorder' => 1],
                    'NEWID6' => ['definition' => '2.2 Fourth', 'score' => 1, 'sortorder' => 2],
                ]],
            ]],
        ];
        $controller->update_definition($definition);
        $controller = $manager->get_controller('benchmarks');
        $assign = new \assign($context, $cm, $course);
        return [$course, $student, $cm, $assign, $controller];
    }

    /**
     * Grade a student by ticking the first $ticks items, with a remark on each ticked item.
     *
     * @param \assign $assign
     * @param \gradingform_benchmarks_controller $controller
     * @param int $userid
     * @param int $ticks
     */
    protected function grade_with_benchmarks(\assign $assign, $controller, int $userid, int $ticks): void {
        $groups = [];
        $n = 0;
        foreach ($controller->get_definition(true)->checklist_groups as $gid => $group) {
            $groups[$gid] = ['items' => []];
            foreach ($group['items'] as $iid => $item) {
                $groups[$gid]['items'][$iid] = $n++ < $ticks ? ['id' => $iid, 'remark' => 'Remark ' . $iid] : [];
            }
        }
        $assign->save_grade($userid, (object) [
            'attemptnumber' => -1,
            'addattempt' => 0,
            'workflowstate' => '',
            'applytoall' => 0,
            'sendstudentnotifications' => false,
            'advancedgrading' => ['groups' => $groups],
            'assignfeedbackcomments_editor' => ['text' => '', 'format' => FORMAT_HTML],
        ]);
    }
}
