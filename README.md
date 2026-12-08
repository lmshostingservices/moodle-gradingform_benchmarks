# Assignment Benchmarks (gradingform_benchmarks)

## Summary

An advanced grading method for Moodle™ assignments: assessors tick benchmarks grouped into criteria, add remarks, and the grade is worked out from the ticked items. Benchmarks can be imported from training.gov.au units of competency.

## Description

Assignment Benchmarks is a checklist-style advanced grading method, based on the Open LMS Checklist grading method. A teacher builds groups of benchmarks, each with a point value. While grading, the assessor ticks the benchmarks the learner has met and can write a remark against each one; the grade is calculated from the ticked items.

For Australian vocational training, the editor can import Elements, Performance Criteria, Performance Evidence and Knowledge Evidence straight from a unit of competency on training.gov.au, with automatic numbering. Benchmarks can also be pasted in bulk, one per line.

The benchmark editor is unlocked with an LMS Labs account (Site ID and API key). Grading with existing benchmark forms keeps working if lms-labs.com cannot be reached.

## Current release

Version 1.2.44 (December 2026): database table names now start with the plugin name; privacy metadata lists lms-labs.com and training.gov.au. See CHANGELOG.md.

## Settings

Grading-method plugins have no entry in Moodle's settings tree, so the settings page is at
`/grade/grading/form/benchmarks/admin.php` (site administrators). It holds the LMS Labs Site ID and
API key (needed to unlock the editor) and the optional training.gov.au web-service username and password.
If RPL Kit (local_rplkit) is installed, the page is also linked under Site administration -> RPL Kit.

## Requirements

Moodle 4.2 or later. Tested on 4.4, 4.5, 5.0, 5.1, 5.2 and 5.3. The training.gov.au web-service fallback
needs the PHP SOAP extension.

## Privacy and outside services

- lms-labs.com: the Site ID and API key are sent to check whether the editor is unlocked. No user data is sent.
- training.gov.au: when a teacher imports a unit, its code is sent to fetch the unit. No user data is sent.
- Ticked benchmarks and remarks are stored in your Moodle site and covered by the Privacy API.

## Licence

GNU GPL v3 or later. Based on the Open LMS Checklist grading method (Copyright Open LMS).

Moodle™ is a registered trademark of Moodle Pty Ltd.
