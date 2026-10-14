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

namespace gradingform_benchmarks\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * External function to fetch a unit of competency from training.gov.au.
 *
 * Only users who can manage grading forms may call it (it makes outbound requests to TGA).
 *
 * @package    gradingform_benchmarks
 * @copyright  2025 AI Grader <support@lmshostingservices.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_unit extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'code' => new external_value(PARAM_ALPHANUMEXT, 'Unit of competency code'),
            'contextid' => new external_value(PARAM_INT, 'Context of the grading form being edited', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Fetch the unit.
     *
     * @param string $code
     * @param int $contextid
     * @return array
     */
    public static function execute(string $code, int $contextid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['code' => $code, 'contextid' => $contextid]);
        $code = strtoupper(trim($params['code']));

        if ($params['contextid']) {
            $context = \context::instance_by_id($params['contextid']);
            self::validate_context($context);
            require_capability('moodle/grade:managegradingforms', $context);
        } else {
            $context = \context_system::instance();
            self::validate_context($context);
            $courses = get_user_capability_course('moodle/grade:managegradingforms', $USER->id, false, '', '', 1);
            if (!has_capability('moodle/grade:managegradingforms', $context) && empty($courses)) {
                throw new \required_capability_exception($context, 'moodle/grade:managegradingforms', 'nopermissions', '');
            }
        }

        // The TGA requests can be slow: release the session lock so the user's other requests are not blocked.
        \core\session\manager::write_close();

        $tga = new \gradingform_benchmarks\tga\training_component();
        $unit = $tga->get_unit($code);

        if (!$unit) {
            $reason = $tga->get_last_error();
            $key = in_array($reason, ['nocredentials', 'nosoap', 'invalidcode'], true) ? 'unitnotfound_' . $reason : 'unitnotfound';
            return [
                'success' => false,
                'code' => $code,
                'title' => '',
                'elements' => [],
                'performanceevidence' => [],
                'knowledgeevidence' => [],
                'assessmentconditions' => [],
                'error' => get_string($key, 'gradingform_benchmarks', $code),
            ];
        }

        $elements = [];
        foreach ($unit['elements'] as $el) {
            $pcs = [];
            foreach ($el['criteria'] ?? array_map(fn($t) => ['code' => '', 'text' => $t], $el['performanceCriteria']) as $pc) {
                $pcs[] = ['code' => (string) $pc['code'], 'text' => (string) $pc['text']];
            }
            $elements[] = ['code' => (string) $el['code'], 'name' => (string) $el['name'], 'performancecriteria' => $pcs];
        }
        $wrap = fn(array $items) => array_map(fn($t) => ['text' => (string) $t], array_values($items));

        return [
            'success' => true,
            'code' => $unit['code'] ?: $code,
            'title' => $unit['title'],
            'elements' => $elements,
            'performanceevidence' => $wrap($unit['performanceEvidence'] ?? []),
            'knowledgeevidence' => $wrap($unit['knowledgeEvidence'] ?? []),
            'assessmentconditions' => $wrap($unit['assessmentConditions'] ?? []),
            'error' => '',
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $textlist = fn(string $desc) => new external_multiple_structure(
            new external_single_structure(['text' => new external_value(PARAM_TEXT, $desc)])
        );
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the fetch was successful'),
            'code' => new external_value(PARAM_TEXT, 'Unit code'),
            'title' => new external_value(PARAM_TEXT, 'Unit title'),
            'elements' => new external_multiple_structure(
                new external_single_structure([
                    'code' => new external_value(PARAM_TEXT, 'Element code'),
                    'name' => new external_value(PARAM_TEXT, 'Element name'),
                    'performancecriteria' => new external_multiple_structure(
                        new external_single_structure([
                            'code' => new external_value(PARAM_TEXT, 'Performance criterion code, e.g. 1.1', VALUE_OPTIONAL),
                            'text' => new external_value(PARAM_TEXT, 'Performance criterion text'),
                        ])
                    ),
                ])
            ),
            'performanceevidence' => $textlist('Performance evidence item'),
            'knowledgeevidence' => $textlist('Knowledge evidence item'),
            'assessmentconditions' => $textlist('Assessment condition'),
            'error' => new external_value(PARAM_TEXT, 'Error message if failed'),
        ]);
    }
}
