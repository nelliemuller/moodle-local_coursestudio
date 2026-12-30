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
 * Regression coverage for authorisation and escaped output.
 *
 * @covers \local_coursestudio\activity_catalog
 */
final class review_test extends \advanced_testcase {
    /**
     * Editing teachers may author; students and non-editing teachers may not.
     */
    public function test_authoring_permissions_and_catalog(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        foreach (['editingteacher' => true, 'teacher' => false, 'student' => false] as $role => $allowed) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $course->id, $role);
            $this->setUser($user);
            $this->assertSame($allowed, has_capability('local/coursestudio:use', $context) &&
                has_capability('moodle/course:manageactivities', $context));
            $catalog = activity_catalog::available($context, $course);
            $this->assertSame($allowed, isset($catalog['page']));
        }
    }

    /**
     * The native template escapes teacher-entered text and attribute values.
     */
    public function test_template_escapes_teacher_content(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $payload = '<script>alert("test")</script>';
        foreach ([0, 4] as $rows) {
            $html = $OUTPUT->render_from_template('local_coursestudio/field', [
                'id' => 'test', 'name' => 'test', 'label' => 'Label',
                'value' => $payload, 'limit' => 254, 'rows' => $rows, 'required' => true,
            ]);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
            $this->assertStringContainsString($rows ? '<textarea' : '<input', $html);
        }
    }
}
