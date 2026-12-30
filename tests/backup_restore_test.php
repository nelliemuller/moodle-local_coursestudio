<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * AI Course Studio.
 *
 * @package    local_coursestudio
 * @copyright  2026 Nellie Deutsch
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursestudio;

use local_coursestudio\local\draft_store;

/**
 * Verify real Moodle course backups, including the user-data setting.
 *
 * @covers \backup_local_coursestudio_plugin
 * @covers \restore_local_coursestudio_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Private drafts follow mapped authors and native modules on user-data restore.
     * A backup without user data must not contain the private draft.
     */
    public function test_backup_restore_private_drafts(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1]);
        $section = get_fast_modinfo($course)->get_section_info(1, MUST_EXIST);
        $state = draft_store::initial('Saved subject', 'Private draft');
        $state['history'] = [[
            'activity' => 'page', 'title' => 'Page', 'instructions' => 'Content', 'status' => 'created', 'cmid' => $page->cmid,
        ]];
        $lock = draft_store::lock($teacher->id, $course->id, $section->id);
        try {
            draft_store::save($teacher->id, $course->id, $section->id, 0, $state);
        } finally {
            $lock->release();
        }
        $cases = [[false, false, false], [true, true, false], [true, false, false], [true, false, true]];
        foreach ($cases as [$includeusers, $anonymize, $preexisting]) {
            $bc = new \backup_controller(
                \backup::TYPE_1COURSE,
                $course->id,
                \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id
            );
            try {
                $bc->get_plan()->get_setting('users')->set_value($includeusers);
                if ($includeusers) {
                    $bc->get_plan()->get_setting('anonymize')->set_value($anonymize);
                }
                $bc->execute_plan();
                $backupid = $bc->get_backupid();
                $archive = $bc->get_results()['backup_destination'];
                get_file_packer('application/vnd.moodle.backup')->extract_to_pathname(
                    $archive,
                    $CFG->tempdir . '/backup/' . $backupid
                );
            } finally {
                $bc->destroy();
            }
            $target = $this->getDataGenerator()->create_course(['numsections' => 1]);
            if ($preexisting) {
                $targetsection = get_fast_modinfo($target)->get_section_info(1, MUST_EXIST);
                $lock = draft_store::lock($teacher->id, $target->id, $targetsection->id);
                try {
                    draft_store::save($teacher->id, $target->id, $targetsection->id, 0, draft_store::initial('Existing work'));
                } finally {
                    $lock->release();
                }
            }
            $rc = new \restore_controller(
                $backupid,
                $target->id,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id,
                \backup::TARGET_EXISTING_ADDING
            );
            try {
                $rc->execute_precheck();
                $rc->execute_plan();
            } finally {
                $rc->destroy();
            }
            $records = $DB->get_records(draft_store::TABLE, ['courseid' => $target->id]);
            if (!$includeusers || $anonymize) {
                $this->assertEmpty($records);
                continue;
            }
            $this->assertCount(1, $records);
            $record = reset($records);
            $this->assertEquals($teacher->id, $record->userid);
            $restored = json_decode($record->draftdata, true, 64, JSON_THROW_ON_ERROR);
            if ($preexisting) {
                $this->assertSame('Existing work', $restored['subject']);
                continue;
            }
            $this->assertSame('Saved subject', $restored['subject']);
            $newcmid = $restored['history'][0]['cmid'];
            $this->assertNotEquals($page->cmid, $newcmid);
            $this->assertTrue($DB->record_exists('course_modules', [
                'id' => $newcmid, 'course' => $target->id, 'section' => $record->sectionid,
            ]));
        }
    }
}
