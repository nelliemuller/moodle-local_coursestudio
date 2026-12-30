# Release history

## 0.3.0-rc3 (2026122901)

* Strengthen category capability enforcement and require typed HTTP parameters.
* Constrain and validate JSON transport for new-course activity drafts.
* Remove legacy authoring session access; preserve database drafts.
* Include complete draft metadata and AI subsystem disclosure in Privacy API.
* Implement section-level backup and restore with user privacy, mapped module IDs and no overwrites.
* Add transport, restore validation and live Moodle backup/restore regression tests.

## 0.3.0-rc2 (2026122900)

* Move both authoring screens into GPL-licensed Mustache templates and the Moodle Output API.
* Translate validation field labels and unit numbering.
* Require a session-key-protected POST before importing old session plans.
* Add role and escaping regression tests, a CI workflow and review checklist.
* Keep existing draft schema and contents unchanged.

## 0.3.0-rc1 (2026121800)

* Persist section-specific author drafts and created/native-setup item history.
* Save on Previous/Next and course overview navigation, and advance after creation.
* Retain subject, description, optional AI instructions, selections and reviewed text.
* Add concurrency checking and transactional recording of created native module IDs.
* Recover earlier session-based plans when they are still available.
* Preserve dynamic activity/resource selectors, multiple selections and manual authoring.
* Provide a course-level capability, Privacy API provider and deletion observers.
* Add GPL notices, translated UI strings, install/upgrade schema and Moodle PHPUnit tests.
* Keep advanced module types in a transparent native Moodle configuration workflow.

Pending release gates: run PHP syntax, PHPUnit, Moodle functional tests and official
Marketplace code checks on Moodle 5.3; prepare reviewer screenshots and repository URL.
