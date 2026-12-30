# Marketplace release gates for AI Course Studio

This is a reusable release checklist, not a claim of Marketplace approval or a green CI run.

## Source review

| Concern | Implementation in this release | Required evidence before release |
| --- | --- | --- |
| GPL notices in PHP, JS and templates | GPL v3+ license and headers; no custom JS; all three templates have notices | Archive-wide header check |
| Moodle output and localization | Both pages use render_from_template; core select and autocomplete; English language strings including validation labels | Mustache lint, translation and browser checks |
| Authentication, permissions, CSRF | require_login, course and module capabilities, sesskey-protected POST; private author scope and stable section ID | Role, guest, forged POST, course/section switching tests |
| XSS and input handling | Mustache escaping, server-validated fields and catalog, escaped plain-text history, core policy formatting | XSS regression and manual malicious input test |
| Privacy and external AI | Database metadata, privacy export and deletion, core AI subsystem and policy, no plugin API keys or direct provider requests | Privacy export/deletion test and provider-on/off test |
| Draft lifecycle | Stable section key, revision checks, locks, deletion observers, persistent history | Draft isolation, concurrency, reordering and next/previous tests |
| Backup and restore | Section-level draft backup only with user data and non-anonymised backups; restore author and section mappings, remap native activities, preserve existing drafts | Exercise full, anonymised, non-user and partial backups and restores |
| Gradebook and events | Local plugin has no grade items or learner submissions; native modules own events and grading. Draft parent deletions use core events | Verify core module creation and applicable event requirements |
| API, AMD and AJAX | Core module APIs, Moodle core autocomplete; no custom AJAX, external endpoint or AMD build to distribute | Official CI and functional checks |
| Install and upgrade | XMLDB, upgrade savepoints; RC3 adds no columns and preserves RC1/RC2 drafts | Fresh install, RC1 upgrade, uninstall and clean reinstall on disposable Moodle |
| Access and inclusion | Explicit labels, native buttons, current section indicator, responsive rows | Keyboard, screen-reader, zoom and mobile checks |
| Repository and support | CI workflow included | Publish source repository and public issue tracker; verify URLs |
| Documentation and listing | README, version history, supported feature boundaries, GPL | Actual screenshots, Marketplace listing, correct compatibility metadata |

## Automated release gate

Place the contents of the coursestudio directory at the root of a source repository.
The included GitHub Actions workflow provisions clean Moodle 5.3 test instances
with PHP 8.3/8.4 and PostgreSQL/MariaDB. It runs the official Moodle Plugin CI
syntax, coding style, PHPDoc, metadata, savepoints, template, frontend and PHPUnit checks.
Do not suppress failures; inspect warnings and correct them before submitting.
The workflow is included for reproducibility; it has not been executed against a
real Moodle instance in the packaging environment.

## Manual gate

Use a disposable Moodle installation, not a production learning site. Follow
the complete manual acceptance steps in README.md. Inspect the actual logs,
verify no selectors or draft content are lost, and capture screenshots that
contain no personal information. Verify the exact ZIP hash after testing.
The new-course wizard and existing-course workspace both need browser testing.

## Current official sources

* https://docs.moodle.org/503/en/Contributed_code_FAQ
* https://moodledev.io/general/community/plugincontribution/codeprechecks
* https://moodlehq.github.io/moodle-plugin-ci/
* https://github.com/moodlehq/moodle-plugin-ci/blob/main/gha.dist.yml

The older Plugins Directory checklist is useful for technical history but is
explicitly marked legacy. Follow the current Marketplace submission guidelines
linked from the Moodle 5.3 FAQ at submission time.


## RC3 response to independent Plugin Reviewer report

RC2 report identified AUTH002 (10), SEC011 (7), BACKUP001 (1), PRIV001 (1)
and SEC010 (2). RC3 adds explicit category-level capability enforcement before
wizard access and POST actions; removes all raw HTTP parameter types; uses
Moodle-cleaned base64 and strict JSON validation for hidden activity details;
implements scoped backup and restore; declares every draft column in privacy
metadata and identifies AI subsystem data; and removes obsolete session access.
No database schema change. Re-run the independent review against this exact ZIP.
The automated review is not official Marketplace approval. Do not suppress real
findings or assume that a static clean report proves runtime functionality.
