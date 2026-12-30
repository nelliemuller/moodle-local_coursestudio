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

/**
 * Tests for native course activity creation and author permissions.
 *
 * @covers \local_coursestudio\course_builder
 * @covers \local_coursestudio\activity_catalog
 */
final class course_builder_test extends \advanced_testcase {
    /**
     * Check native hidden creation in the chosen section, including repeated module types.
     */
    public function test_create_items_in_selected_section(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $section = get_fast_modinfo($course)->get_section_info(2, MUST_EXIST);
        $items = [
            ['activity' => 'page', 'title' => 'Page one', 'instructions' => 'First'],
            ['activity' => 'page', 'title' => 'Page two', 'instructions' => 'Second'],
            ['activity' => 'forum', 'title' => 'Discussion', 'instructions' => 'Discuss'],
            ['activity' => 'label', 'title' => 'Introduction', 'instructions' => 'Welcome to the section'],
        ];
        $ids = course_builder::create_items($course, 2, $items);
        $this->assertCount(4, $ids);
        $this->assertCount(4, array_unique($ids));
        foreach ($ids as $id) {
            $record = $DB->get_record('course_modules', ['id' => $id], '*', MUST_EXIST);
            $this->assertEquals($section->id, $record->section);
            $this->assertEquals(0, $record->visible);
        }
    }

    /**
     * Learners cannot create content through the builder.
     */
    public function test_student_cannot_create_items(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        course_builder::create_items($course, 1, [
            ['activity' => 'page', 'title' => 'No', 'instructions' => 'No'],
        ]);
    }
}
