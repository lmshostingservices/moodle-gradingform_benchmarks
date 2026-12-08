## [v1.2.44] - 2026-12-08

### Changed
- Database tables are renamed to start with the plugin name (gradingform_benchmarks_grp, _items, _fills), as Moodle requires. Upgrading renames the existing tables in place, so no grading data is lost.
- The tables are now defined in db/install.xml, so Moodle creates them on install and removes them on uninstall.
- Privacy: lms-labs.com (unlock check) and training.gov.au (unit import) are declared as outside services. Neither receives user data.
- Settings help, the unlock message and file headers say LMS Labs instead of an old product name.
- README: what the plugin does, privacy and outside services, credit to the Open LMS Checklist grading method.

## [v1.2.43] - 2026-12-07

Code-quality release: passes Moodle's plugin checks (coding style, documentation comments,
stylesheet, templates). No changes to features or settings.

### Fixed
- Installs cleanly on PHP 8.4 (Moodle 5.0 and later): two navigation methods declared an implicitly
  nullable parameter, which PHP 8.4 reports as deprecated and Moodle's installer treats as an error.
- A grade of 0 under "Reopen until pass" opens exactly one new attempt. On Moodle versions whose own
  reopen check already treats the 0 as a fail, the plugin added a second attempt on top of Moodle's;
  it now leaves those to Moodle. Where it does add the attempt itself, that no longer fails with
  "A required parameter (sesskey) was missing" when the grade is saved without a form post (for
  example from the grading panel or a web service).
- The grading panel's per-item points are kept in a valid data-score attribute, and its example
  template data is valid JSON.
- The editor's delete icons are image files in pix/ instead of inline data: URLs, and the stylesheet
  no longer uses !important.

## [v1.2.42] - 2026-10-14

### Added
- Privacy: the remarks and results a grader records are now exported for that grader
  (`export_user_data()`, with `get_contexts_for_userid()` / `get_users_in_context()`). Core grading
  exports a rater's grading instances but not the method's own records, so this closes a real gap.
  A grader's delete request keeps the grading records of the students they assessed (as core grading
  and assignment feedback do); deleting a whole context deletes everything in it. Students' own
  export and delete requests continue to go through the activity (`gradingform_provider_v2`).

### Changed
- Multi-line calls reformatted so the first argument starts on the next line (renderer, lib, editor,
  grading-panel web service, backup, tests).

## [v1.2.41] - 2026-10-14

### Changed
- Release-pipeline fixes: settings page uses PARAM_TEXT for the API key and TGA username (the TGA password
  keeps PARAM_RAW_TRIMMED with a pipeline-ignore note: passwords must be stored exactly as typed); tests no
  longer write to $_POST; preview.php checks capabilities (graders, or students with
  gradingform/benchmarks:viewresults); one statement per line in the renderer; multi-line call layout
  and comment capitalisation tidied; language strings no longer start in capitals ("Note:", "Web service
  username (training.gov.au)").

## [v1.2.40] - 2026-10-14

### Fixed
- **Settings could not be entered**: Moodle never loads `settings.php` for grading-method plugins, so the
  AI Grader Site ID / API key had no settings page. On sites without `local_aiconfig` the editor stayed
  locked with no way to unlock it. Settings now live on `grade/grading/form/benchmarks/admin.php`
  (site administrators), linked from the unlock notice. The dead `settings.php` is removed.
- **training.gov.au import**: the TGA web-service fallback sent credentials as HTTP basic auth; it now sends
  the WS-Security UsernameToken header TGA requires. Credentials can be entered on the new settings page
  (previously only `$CFG->TGA_USERNAME`). A missing PHP SOAP extension no longer causes a fatal error.
  The 15-package retry loop (up to ~2.5 minutes per lookup) is removed. Results are cached for 30 days.
  Performance criterion codes (1.1, 1.2) and assessment conditions are now returned.
- **TGA web service access**: `gradingform_benchmarks_get_unit` could be called by any logged-in user,
  including students, to trigger outbound requests. It now requires `moodle/grade:managegradingforms`.
- **Session lock**: the TGA client closed the PHP session in the middle of any page that used it; only the
  web service does this now.
- **Privacy**: student results and assessor remarks (`gradingbench_fills`) were declared as "no personal
  data". The plugin now implements the grading privacy provider, so they are included in data exports.
- **Unit tests**: the generator still used the old method name "checklist", so 11 of 17 tests failed.
  Fixed, and 8 tests added (privacy, TGA parsing/caching/access, zero-grade reopen observer): 25 tests.
- Editor form validation discarded the parent form's errors.

### Changed
- Requires Moodle 4.2 or later (the grading-panel web services already used the 4.2 `core_external` API).
  Tested on Moodle 4.4, 4.5, 5.0, 5.1, 5.2 and 5.3; `$plugin->supported` updated to [402, 503].

## [v1.2.39] - 2026-08-29

### Changed
- RELEASE RECOVERY: Republished the reviewed authoritative source under a new immutable tag because the historical tag contained a different source tree. No functional changes.

# Changelog - Assignment Benchmarks

All notable changes to this plugin will be documented in this file.

## [1.2.31] - 2026-04-23

### Fixed
- **AMD DEFINE FIX**: Converted `amd/build/grades/grader/gradingpanel.js` and `gradingpanel.min.js` from ES module syntax (`import`/`export` statements) to RequireJS `define()` format. ES module `import` statements in any AMD build file cause RequireJS to throw a SyntaxError when loading `core/first`, generating "No define call for core/first" and silently aborting the entire AMD module chain — hiding Moodle's primary and secondary navigation menus site-wide. No PHP, DB schema, or functional changes. version.php → 2026042300031.

## [1.2.30] - 2026-04-22

### Fixed
- **AMD ENCODING FIX**: Scrubbed all non-ASCII characters from AMD JS files. No PHP/DB changes. version.php → 2026042200030.

## [1.2.16] - 2026-03-20

### Fixed
- BUG-DB-NAME-LENGTH: All three DB tables renamed so that `mdl_` + table name is under 28 characters total. `gradingbench_grp` (20), `gradingbench_items` (22), `gradingbench_fills` (22). Upgrade step handles all prior install states (original, v1.2.15, v1.2.16a).

## [1.2.8] - 2026-01-07

### Changed
- **New trash icon for delete buttons** - Replaced crude "XX" text with proper SVG trash icons
- **Improved delete button styling** - Added border, hover states with red highlight, hidden text overflow

## [1.2.7] - 2025-12-24

### Fixed
- **Removed duplicate pts/points text** - Score display no longer shows redundant "pts" and "points" labels
- **Added more padding between criteria** - Improved visual spacing for better readability

## [1.2.6] - 2025-12-24

### Changed
- **Score display redesign** - New bordered box design for point values
- **Points label styling** - Cleaner typography with primary color theming
- **Primary color integration** - Score elements now respect site's primary color

## [1.2.5] - 2025-12-23

### Fixed
- **Fixed all file path references** - Changed remaining `/checklist/` paths to `/benchmarks/` throughout the codebase

## [1.2.4] - 2025-12-23

### Fixed
- **Fixed install.xml PATH attribute** - Changed from `grade/grading/form/checklist/db` to `grade/grading/form/benchmarks/db` to match actual install directory

## [1.2.3] - 2025-12-23

### Fixed
- **Renamed constant `CHECKLIST` to `BENCHMARKS`** - Prevents conflict with old gradingform_checklist plugin. You can now have both plugins installed side-by-side without constant redefinition errors.

## [1.2.2] - 2025-12-23

### Fixed
- **Removed `.kow-plugin.php`** - Leftover moodle.org metadata file that could cause "headers already sent" errors on some server configurations

### Verified
- All PHP files confirmed BOM-free (no UTF-8 byte order marks)
- No closing `?>` tags in any PHP files (Moodle best practice)
- Clean ZIP packaging with correct folder structure

## [1.2.1] - 2025-12-23

### Added
- **Explicit capabilities** in `db/access.php`:
  - `gradingform/benchmarks:editdefinition` - Create/edit benchmark forms
  - `gradingform/benchmarks:grade` - Grade using benchmarks  
  - `gradingform/benchmarks:viewresults` - View grading results
- **Enhanced language strings** with clearer terminology:
  - "Checked" → "Achieved"
  - "Unchecked" → "Not achieved"
  - "Add group" → "Add benchmark group"
  - Plugin help text explaining what benchmarks means
- **Capability language strings** for admin UI
- **Moodle 5.x support declaration** via `$plugin->supported = [400, 500]`
- **Comprehensive README.md** with:
  - Clear explanation of what "benchmarks" means in this context
  - Intended use cases and workflow
  - Differences from rubrics and marking guides
  - Known limitations
  - Upgrade notes
  - Capability documentation
- **CHANGELOG.md** for version tracking and upgrade notes

### Changed
- Maturity confirmed as MATURITY_STABLE (production-ready)

## [1.2.0] - 2025-12-23

### Changed
- **RENAMED**: Plugin component from `gradingform_checklist` to `gradingform_benchmarks`
- **NEW INSTALL PATH**: `/grade/grading/form/benchmarks/` (was `/grade/grading/form/checklist/`)
- All PHP class names, backup classes, and language files updated
- 17 language files renamed and updated

### Added
- **Explicit capabilities** in `db/access.php`:
  - `gradingform/benchmarks:editdefinition` - Create/edit benchmark forms
  - `gradingform/benchmarks:grade` - Grade using benchmarks  
  - `gradingform/benchmarks:viewresults` - View grading results
- **Enhanced language strings** with clearer terminology (achieved/not achieved)
- **Plugin help text** explaining benchmark concept
- **Comprehensive README** with use cases, workflow, limitations

### Upgrade Notes
- If upgrading from `gradingform_checklist`: Uninstall old plugin first
- Install new plugin to `/grade/grading/form/benchmarks/`
- Grading data structure unchanged - no data migration needed

## [1.1.0] - 2025-12-22

### Added
- **TGA Import** from training.gov.au
  - Fetch Elements & Performance Criteria
  - Fetch Performance Evidence
  - Fetch Knowledge Evidence
  - Auto-numbering (1, 1.1, 1.2...)
- Web service endpoint for TGA unit lookup

## [1.0.0] - 2025-12-20

### Added
- Initial release based on Open LMS Checklist
- **Bulk Paste Builder** - Create checklists from pasted text
- Support for numbered outlines, CSV, and Markdown formats
- Premium SaaS styling with Inter font
- Mobile-first responsive design (768px/480px breakpoints)
- Full-width layouts for better content visibility
- CSS variables for easy theming
- Moodle 4.0 - 5.x compatibility
- PHP 8.0 - 8.4 support
- Full backup/restore support
- 17 language translations
