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

defined('MOODLE_INTERNAL') || die();

/** Activity types available to the current author. */
final class activity_catalog {
    /**
     * Return enabled module types the author can add in the given context.
     *
     * @param \context $context Authoring context.
     * @param \stdClass|null $course Course, when known.
     * @return array Module code to localized module name.
     */
    public static function available(\context $context, ?\stdClass $course = null): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $options = [];
        foreach ($DB->get_records('modules', ['visible' => 1], 'name', 'id, name') as $module) {
            if (!\core_component::get_plugin_directory('mod', $module->name)
                    || !has_capability('mod/' . $module->name . ':addinstance', $context)
                    || ($course && !course_allowed_module($course, $module->name))) {
                continue;
            }
            $options[$module->name] = get_string('modulename', 'mod_' . $module->name);
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);
        return $options;
    }
}
