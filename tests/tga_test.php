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

#[\PHPUnit\Framework\Attributes\CoversClass(tga\training_component::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\get_unit::class)]
/**
 * training.gov.au fetch tests (no network: parsing, validation, caching, web service access).
 *
 * @package    gradingform_benchmarks
 * @category   test
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \gradingform_benchmarks\tga\training_component
 * @covers     \gradingform_benchmarks\external\get_unit
 */
final class tga_test extends \advanced_testcase {
    /**
     * Unit text published as HTML paragraphs and list items is parsed, keeping PC codes.
     */
    public function test_parse_html_unit(): void {
        $html = '<div><p>Application</p><p>This unit describes the skills required to work safely in an office.</p>'
            . '<p>Elements and Performance Criteria</p>'
            . '<p>1. Work safely</p><p>1.1 Follow workplace procedures</p><p>1.2 Use PPE &amp; equipment</p>'
            . '<p>2. Report hazards</p><p>2.1 Identify hazards</p>'
            . '<p>Performance Evidence</p><li>contributed to safety on at least two occasions; reported a hazard</li>'
            . '<p>Knowledge Evidence</p><li>duty holders</li><li>duty holders</li><li>hierarchy of control.</li>'
            . '<p>Assessment Conditions</p><li>Workplace or simulated environment</li></div>';
        $unit = (new tga\training_component())->parse_xml_content($html);
        $this->assertCount(2, $unit['elements']);
        $this->assertSame('Work safely', $unit['elements'][0]['name']);
        $this->assertSame(['code' => '1.2', 'text' => 'Use PPE & equipment'], $unit['elements'][0]['criteria'][1]);
        $this->assertSame(['Follow workplace procedures', 'Use PPE & equipment'], $unit['elements'][0]['performanceCriteria']);
        $this->assertSame(['Contributed to safety on at least two occasions', 'Reported a hazard'], $unit['performanceEvidence']);
        $this->assertSame(['Duty holders', 'Hierarchy of control'], $unit['knowledgeEvidence']);
        $this->assertSame(['Workplace or simulated environment'], $unit['assessmentConditions']);
    }

    /**
     * A file without unit text (e.g. a template export) yields no elements.
     */
    public function test_parse_template_without_content(): void {
        $xml = '<?xml version="1.0"?><AuthorIT><Objects><Style><Name>Body Text</Name></Style></Objects></AuthorIT>';
        $this->assertSame([], (new tga\training_component())->parse_xml_content($xml)['elements']);
    }

    /**
     * Invalid codes are rejected without any network request; cached units are served from cache.
     */
    public function test_validation_and_cache(): void {
        $this->resetAfterTest();
        $tga = new tga\training_component();
        $this->assertNull($tga->get_unit('../etc'));
        $this->assertSame('invalidcode', $tga->get_last_error());

        $unit = ['code' => 'ABC123', 'title' => 'Cached', 'elements' => [['code' => '1', 'name' => 'E',
            'performanceCriteria' => ['x'], 'criteria' => [['code' => '1.1', 'text' => 'x']]]]];
        \cache::make('gradingform_benchmarks', 'tgaunits')->set('ABC123', $unit);
        $this->assertSame($unit, $tga->get_unit('abc123'));
        tga\training_component::purge_cache();
        $this->assertFalse(\cache::make('gradingform_benchmarks', 'tgaunits')->get('ABC123'));
    }

    /**
     * Students cannot use the web service; teachers who manage grading forms can.
     */
    public function test_get_unit_access(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        \cache::make('gradingform_benchmarks', 'tgaunits')->set('ABC123', [
            'code' => 'ABC123',
            'title' => 'Cached',
            'elements' => [
                ['code' => '1', 'name' => 'E', 'performanceCriteria' => ['x'], 'criteria' => [['code' => '1.1', 'text' => 'x']]],
            ],
            'assessmentConditions' => ['Simulated'],
        ]);

        $this->setUser($student);
        try {
            external\get_unit::execute('ABC123');
            $this->fail('Student was allowed to call get_unit.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($teacher);
        $result = external\get_unit::execute('ABC123', (int) \context_course::instance($course->id)->id);
        $result = \core_external\external_api::clean_returnvalue(external\get_unit::execute_returns(), $result);
        $this->assertTrue($result['success']);
        $this->assertSame('1.1', $result['elements'][0]['performancecriteria'][0]['code']);
        $this->assertSame('Simulated', $result['assessmentconditions'][0]['text']);
    }
}
