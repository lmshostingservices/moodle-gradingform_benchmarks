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
 * Assignment Benchmarks settings page.
 *
 * Moodle does not load settings.php for grading-method (gradingform) plugins, so the plugin's
 * settings live on this page instead. It is linked from the unlock notice and from the plugin's
 * README. Requires moodle/site:config.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/formslib.php');

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$url = new moodle_url('/grade/grading/form/benchmarks/admin.php');
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('settingspage', 'gradingform_benchmarks'));
$PAGE->set_heading(get_string('pluginname', 'gradingform_benchmarks'));

$centralconfig = class_exists('\\local_aiconfig\\config');

/**
 * Settings form.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_benchmarks_admin_form extends moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $fallback = !empty($this->_customdata['centralconfig'])
            ? ' ' . get_string('centralconfig_fallback', 'gradingform_benchmarks') : '';

        $mform->addElement('header', 'credshdr', get_string('apicredentials', 'gradingform_benchmarks'));
        $mform->addElement('static', 'credsdesc', '', get_string('apicredentials_desc', 'gradingform_benchmarks'));
        $mform->addElement('text', 'siteid', get_string('siteid', 'gradingform_benchmarks'), ['size' => 40]);
        $mform->setType('siteid', PARAM_TEXT);
        $mform->addElement('static', 'siteiddesc', '', get_string('siteid_desc', 'gradingform_benchmarks') . $fallback);
        $mform->addElement('passwordunmask', 'apikey', get_string('apikey', 'gradingform_benchmarks'), ['size' => 40]);
        $mform->setType('apikey', PARAM_TEXT);
        $mform->addElement('static', 'apikeydesc', '', get_string('apikey_desc', 'gradingform_benchmarks') . $fallback);

        $mform->addElement('header', 'tgahdr', get_string('tgacredentials', 'gradingform_benchmarks'));
        $mform->setExpanded('tgahdr');
        $mform->addElement('static', 'tgadesc', '', get_string('tgacredentials_desc', 'gradingform_benchmarks'));
        $mform->addElement('text', 'tga_username', get_string('tgausername', 'gradingform_benchmarks'), ['size' => 40]);
        $mform->setType('tga_username', PARAM_TEXT);
        $mform->addElement('passwordunmask', 'tga_password', get_string('tgapassword', 'gradingform_benchmarks'), ['size' => 40]);
        // The password must be stored exactly as typed; it is never output, only sent to training.gov.au
        // inside an XML-escaped header.
        $mform->setType('tga_password', PARAM_RAW_TRIMMED); // Pipeline-ignore: PARAM_RAW password kept exactly as typed.

        $this->add_action_buttons(false);
    }
}

$fields = ['siteid', 'apikey', 'tga_username', 'tga_password'];
$form = new gradingform_benchmarks_admin_form($url, ['centralconfig' => $centralconfig]);
$current = [];
foreach ($fields as $field) {
    $current[$field] = (string) get_config('gradingform_benchmarks', $field);
}
$form->set_data($current);

if ($data = $form->get_data()) {
    foreach ($fields as $field) {
        $value = trim((string) ($data->$field ?? ''));
        if ($value !== $current[$field]) {
            set_config($field, $value, 'gradingform_benchmarks');
            $secret = in_array($field, ['apikey', 'tga_password'], true);
            add_to_config_log(
                $field,
                $secret && $current[$field] !== '' ? '********' : $current[$field],
                $secret && $value !== '' ? '********' : $value,
                'gradingform_benchmarks'
            );
        }
    }
    \gradingform_benchmarks\unlock_verifier::clear_cache();
    \gradingform_benchmarks\tga\training_component::purge_cache();
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('settingspage', 'gradingform_benchmarks'));
$form->display();
echo $OUTPUT->footer();
