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

defined('MOODLE_INTERNAL') || die();

/** Remove private drafts when their parent records are deleted. */
final class observer {
    /**
     * Delete drafts for a deleted course.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records(draft_store::TABLE, ['courseid' => $event->objectid]);
    }

    /**
     * Delete drafts for a deleted section.
     *
     * @param \core\event\course_section_deleted $event Event.
     */
    public static function section_deleted(\core\event\course_section_deleted $event): void {
        global $DB;
        $DB->delete_records(draft_store::TABLE, ['sectionid' => $event->objectid]);
    }

    /**
     * Delete drafts for a deleted user.
     *
     * @param \core\event\user_deleted $event Event.
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $DB->delete_records(draft_store::TABLE, ['userid' => $event->objectid]);
    }
}
