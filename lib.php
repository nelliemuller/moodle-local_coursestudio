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

defined('MOODLE_INTERNAL') || die();

/**
 * Add AI Course Studio to course navigation for authorized course editors.
 *
 * @param navigation_node $parentnode Course navigation node.
 * @param stdClass $course Current course.
 * @param context_course $context Course context.
 */
function local_coursestudio_extend_navigation_course(
    navigation_node $parentnode,
    stdClass $course,
    context_course $context,
): void {
    if ($course->id == SITEID) {
        return;
    }

    if (!has_all_capabilities(['moodle/course:manageactivities', 'local/coursestudio:use'], $context)) {
        return;
    }

    $node = $parentnode->add(
        get_string('pluginname', 'local_coursestudio'),
        new moodle_url(
            '/local/coursestudio/activities.php',
            ['id' => $course->id]
        ),
        navigation_node::TYPE_SETTING,
        null,
        'local_coursestudio'
    );

    $node->set_force_into_more_menu(true);
}
