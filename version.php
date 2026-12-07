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

// This file is part of Moodle - http://moodle.org/
//
// Assignment Benchmarks
// Enhanced grading method with TGA integration for lms-labs.com
// Based on the standard gradingform_benchmarks plugin with bulk paste and training.gov.au import.

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'gradingform_benchmarks';

// Version above official plugin to prevent Moodle "updates".
$plugin->version   = 2026120700; // Released 7 December 2026 as 1.2.43.

// Minimum Moodle version required: 4.2 (the grading panel web services use the core_external API).
$plugin->requires  = 2023042400;

// Tested on Moodle 4.4 - 5.3.
$plugin->supported = [402, 503];

$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.2.43';
