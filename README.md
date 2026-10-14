# Assignment Benchmarks (gradingform_benchmarks)

## Summary

Enhanced advanced grading method with TGA integration.

## Description

Enhanced advanced grading method with TGA integration. Import Elements, Performance Criteria, Performance Evidence, and Knowledge Evidence directly from training.gov.au units. Auto-numbering, bulk paste, premium SaaS styling.

## Current Release

Version 1.2.42 (October 2026): settings page, training.gov.au import fixes, privacy provider, access
checks and a working test suite. See CHANGELOG.md.

## Settings

Grading-method plugins have no entry in Moodle's settings tree, so the settings page is at
`/grade/grading/form/benchmarks/admin.php` (site administrators). It holds the AI Grader Site ID and
API key (needed to unlock the editor) and the optional training.gov.au web-service username and password.
If RPL Kit (local_rplkit) is installed, the page is also linked under Site administration -> RPL Kit.

## Requirements

Moodle 4.2 or later. Tested on 4.4, 4.5, 5.0, 5.1, 5.2 and 5.3. The training.gov.au web-service fallback
needs the PHP SOAP extension.

## Licence

GNU GPL v3 or later.
