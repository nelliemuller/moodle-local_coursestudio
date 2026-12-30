# AI Course Studio 0.3.0 release candidate 3

AI Course Studio is a free, GPL-licensed local Moodle plugin by Dr. Nellie Deutsch.
It helps course editors design and review Moodle activities and resources section by
section, with optional assistance from Moodle's configured AI text generation provider.

## Compatibility

Target: Moodle 5.3 (minimum Moodle build 2026100500). This release candidate requires
a Moodle 5.3 installation and verification before release. Earlier versions and
other course formats are not claimed as tested.

## Install or upgrade

Upload a ZIP containing the single `coursestudio` directory through Site administration
> Plugins > Install plugins, then complete the normal Moodle upgrade. Back up the
Moodle database and files before upgrading from 0.2.2. The upgrade from 0.2.2 creates the
`local_coursestudio_draft` table. The upgrade from RC1 or RC2 does not change the schema
or existing drafts, courses or activities.

In a regular Moodle course, open More > AI Course Studio. By default managers and
editing teachers can use it if they also have Moodle's manage activities capability.
The site's normal module add-instance capability, enabled-module list and course module
restrictions determine each teacher's available options. Custom roles can be granted
`local/coursestudio:use` as needed. Students do not have authoring access by default.

## Existing courses

* The Activities and Resources selectors reflect the modules enabled and available
  to the editor on this Moodle site, including supported third-party modules.
* Enter a subject and description (initially populated from the selected section).
  Additional AI instructions are optional. These fields inform authoring; they do not
  silently rename or rewrite the Moodle course section.
* Choose more than one type, generate with AI or prepare manually. Review and edit the
  titles and contents. Use Add another of this type for repeated module instances.
* Save draft, Previous and Next, and the course overview navigation retain the
  current section's work in Moodle's database. Save before closing the tab; text
  typed without a save or authoring action is not automatically persisted.
* Create items and continue creates supported Pages, Forums and Text and media areas
  hidden from learners. It saves drafts for other modules (including Book, Quiz,
  Assignment, File and third-party modules) as pending native Moodle setup. It advances
  to the next section and retains the created and pending item history.
* Open a pending item's native Moodle setup form in a new tab and copy the prepared
  title and content. After saving the Moodle activity, return to Studio, refresh if
  needed, and link the resulting module from the same section. Pending content can be
  returned to review. This workflow does not fabricate uploads, external tool accounts,
  Book chapters, quiz question banks or third-party module configuration.
* Review and show hidden automatically created activities in Moodle when ready.

## New courses

Site administration > Plugins > Local plugins > AI Course Studio opens the existing
new-course wizard. Category managers need Moodle's course creation, course update,
view hidden courses, manage activities and Page addition permissions in the category.
Optional extra activities are saved to the new course's authoring workspace.
The wizard creates a hidden course with native Pages and optional Forums.
Unsubmitted wizard forms are not persistent before the new course exists.

## AI and privacy

Manual authoring works without an AI provider. For AI authoring, an administrator must
enable Moodle's Generate text action and configure a compatible AI provider. The editor
must accept the Moodle AI policy. AI calls transmit the relevant course and section
context, teacher's subject, description, brief and (during refinement) selected draft
content through Moodle's AI subsystem. Provider fees, privacy terms and availability
depend on site configuration. No separate API key is stored by this plugin. Authors
should not include personal or confidential information unless permitted.

Private saved section drafts are scoped by course, stable section ID and author.
They survive logout and are not shared with other course editors. A full Moodle
backup including user data and the relevant section user data includes these
private drafts. Backups without user data, anonymised backups and ordinary course
imports without users exclude them. Restore preserves mapped authors and sections,
remaps linked activities, and does not overwrite existing drafts. If a linked
activity was not restored, its prepared content remains pending. Moodle core
handles the native course activities. Protect backup files as personal data.
Moodle's Privacy API exposes export and deletion of the private draft records.
Deleting a course, section or user removes the corresponding private drafts.
Existing Moodle activities are not deleted when drafts are deleted.

## Upgrading an old session-only plan

The permanent draft store introduced in RC1 is unchanged. RC3 no longer uses
legacy session-only plans. If an old pre-RC1 session plan is still needed, recover
and save it using RC1 or RC2 before upgrading. Already saved database drafts are
not deleted or modified.

## Testing and review

This is a release candidate, not an approved Marketplace release. Run the Moodle
PHPUnit tests in `local/coursestudio/tests` on a disposable Moodle 5.3 test environment
using Moodle's normal PHPUnit setup. A live Moodle/PHP runtime is required.

Manual acceptance checks on Moodle:

1. Upgrade from 0.2.2; confirm the database table and the plugin version.
2. Log in as an editing teacher and open the course More menu. Verify a student and
   non-editing teacher cannot open the authoring page.
3. Prepare a Page, Forum, Book and a Text and media area in General; Save draft.
   Navigate to Topic 1, return to General, log out, log in and verify all fields.
4. Create the supported items; confirm they are hidden in General (not Topic 1).
   The next section should open. Revisit General to see the created items and
   pending Book content. Open the native Book setup, create chapters in Moodle,
   and link the actual Book to the persisted plan. Confirm no duplicate creation
   when submitting a stale form from another tab.
5. Generate and refine with a configured AI provider; force a provider error and
   verify the saved draft is retained. Repeat with a disabled provider using manual
   authoring. Test module permissions and disabled modules.
6. Verify another editing teacher does not see the first teacher's private drafts.
   Exercise Moodle privacy export and deletion; confirm native course activity data
   remains intact. Test deletion/reordering of course sections on a test course.
7. Test a full backup and restore with users, a backup without users, an anonymised backup, a restore into a course with existing drafts, and partial section/activity restores.
8. Run Moodle Marketplace CI checks (PHP lint, Moodle coding style, PHPDoc, XMLDB,
   and all other applicable checks) before publishing.

License: GNU GPL v3 or later. See LICENSE.txt.

See REVIEW_CHECKLIST.md for the release gates and the automated CI workflow.
