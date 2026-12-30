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
use local_coursestudio\privacy\provider;

/**
 * Tests for durable user drafts, isolation, and privacy deletion.
 *
 * @covers \local_coursestudio\local\draft_store
 * @covers \local_coursestudio\privacy\provider
 */
final class draft_store_test extends \advanced_testcase {
    /**
     * Verify durable data, per-user isolation and optimistic locking.
     */
    public function test_persistent_isolated_draft_and_stale_revision(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $teacher = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $section = get_fast_modinfo($course)->get_section_info(1, MUST_EXIST);
        $state = draft_store::initial('Subject', 'Description');
        $state['activities'] = ['forum', 'assign'];
        $state['resources'] = ['book', 'page'];
        $state['items'] = [
            ['activity' => 'page', 'title' => 'One', 'instructions' => 'Teacher content'],
            ['activity' => 'page', 'title' => 'Two', 'instructions' => 'More content'],
        ];
        $lock = draft_store::lock($teacher->id, $course->id, $section->id);
        try {
            $revision = draft_store::save($teacher->id, $course->id, $section->id, 0, $state);
            $this->assertSame(1, $revision);
            $this->assertSame($state, draft_store::load($teacher->id, $course->id, $section->id)['data']);
            $this->assertSame(0, draft_store::load($other->id, $course->id, $section->id)['revision']);
            $this->expectException(\moodle_exception::class);
            draft_store::save($teacher->id, $course->id, $section->id, 0, $state);
        } finally {
            $lock->release();
        }
    }

    /**
     * The same user's other sections and courses are independent.
     */
    public function test_section_isolation_and_privacy_deletion(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $teacher = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $one = get_fast_modinfo($course)->get_section_info(1, MUST_EXIST);
        $two = get_fast_modinfo($course)->get_section_info(2, MUST_EXIST);
        foreach ([[$teacher->id, $one->id], [$teacher->id, $two->id], [$other->id, $one->id]] as [$userid, $sectionid]) {
            $lock = draft_store::lock($userid, $course->id, $sectionid);
            try {
                draft_store::save($userid, $course->id, $sectionid, 0, draft_store::initial('Draft'));
            } finally {
                $lock->release();
            }
        }
        $context = \context_course::instance($course->id);
        $contextids = provider::get_contexts_for_userid($teacher->id)->get_contextids();
        $this->assertSame([(int) $context->id], array_map('intval', array_values($contextids)));
        provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $teacher,
            'local_coursestudio',
            [$context->id]
        ));
        $this->assertFalse($DB->record_exists(draft_store::TABLE, ['userid' => $teacher->id]));
        $this->assertTrue($DB->record_exists(draft_store::TABLE, ['userid' => $other->id]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists(draft_store::TABLE, ['courseid' => $course->id]));
    }

    /**
     * Earlier session plans retain repeated identical items but do not duplicate on subsequent imports.
     */
    public function test_plan_import_is_idempotent(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $teacher = $this->getDataGenerator()->create_user();
        $item = ['activity' => 'book', 'title' => 'Book', 'instructions' => 'Chapter outline'];
        $plan = [1 => [$item, $item]];
        draft_store::import_plan($teacher->id, $course, $plan);
        draft_store::import_plan($teacher->id, $course, $plan);
        $section = get_fast_modinfo($course)->get_section_info(1, MUST_EXIST);
        $saved = draft_store::load($teacher->id, $course->id, $section->id);
        $this->assertCount(2, $saved['data']['history']);
        $this->assertSame('pending', $saved['data']['history'][0]['status']);
    }
}
