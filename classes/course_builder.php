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
 * Builds a hidden course using Moodle core APIs.
 */
final class course_builder {
    /** @var string[] Required permissions for the new-course wizard. */
    public const REQUIRED_CAPABILITIES = [
        'moodle/course:create',
        'moodle/course:update',
        'moodle/course:viewhiddencourses',
        'moodle/course:manageactivities',
        'mod/page:addinstance',
    ];

    /**
     * Create a hidden course using a reviewed blueprint.
     *
     * @param array $draft Validated blueprint.
     * @param int $categoryid Course category ID.
     * @param string $shortname Unique short name.
     * @return \stdClass Created course.
     */
    public static function create(array $draft, int $categoryid, string $shortname): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');

        $category = \core_course_category::get($categoryid, MUST_EXIST, true);
        $context = \context_coursecat::instance($category->id);
        foreach (self::REQUIRED_CAPABILITIES as $capability) {
            require_capability($capability, $context);
        }
        $hasforums = array_filter(array_column($draft['units'], 'discussion')) !== [];
        if ($hasforums) {
            require_capability('mod/forum:addinstance', $context);
        }

        $lock = \core\lock\lock_config::get_lock_factory('local_coursestudio')->get_lock('create_course', 10);
        if (!$lock) {
            throw new \InvalidArgumentException(
                get_string('legacy_another_course_is_being_created_try_again_sho', 'local_coursestudio')
            );
        }
        try {
            if ($DB->record_exists('course', ['shortname' => $shortname])) {
                throw new \InvalidArgumentException(
                    get_string('legacy_that_short_name_is_already_in_use_enter_a_dif', 'local_coursestudio')
                );
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                $course = create_course((object) [
                    'category' => $category->id,
                    'fullname' => $draft['title'],
                    'shortname' => $shortname,
                    'summary' => self::html($draft['summary']),
                    'summaryformat' => FORMAT_HTML,
                    'format' => 'topics',
                    'numsections' => count($draft['units']),
                    'visible' => 0,
                    'enablecompletion' => !empty($CFG->enablecompletion),
                ]);

                course_create_sections_if_missing($course, range(1, count($draft['units'])));
                foreach ($draft['units'] as $index => $unit) {
                    $number = $index + 1;
                    $section = get_fast_modinfo($course)->get_section_info($number, MUST_EXIST);
                    course_update_section($course, $section, [
                        'name' => $unit['title'],
                        'summary' => self::html($unit['outcomes']),
                        'summaryformat' => FORMAT_HTML,
                    ]);
                    self::activity($course, $number, 'page', 'Lesson', $unit['lesson']);
                    if ($unit['practice'] !== '') {
                        self::activity($course, $number, 'page', 'Practice', $unit['practice']);
                    }
                    if ($unit['discussion'] !== '') {
                        self::activity($course, $number, 'forum', 'Discussion', $unit['discussion']);
                    }
                }
                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
                throw $error;
            }
        } finally {
            $lock->release();
        }
        return $course;
    }


    /**
     * Insert reviewed activities into an existing course section.
     *
     * Existing activities and course settings remain unchanged.
     *
     * @param \stdClass $course Course.
     * @param int $section Section number.
     * @param array $items Reviewed activity items.
     * @return int Number created.
     */
    public static function add_to_existing(
        \stdClass $course,
        int $section,
        array $items
    ): int {
        return count(self::create_items($course, $section, $items));
    }

    /**
     * Add supported hidden modules and return their course-module IDs in order.
     *
     * @param \stdClass $course Course.
     * @param int $section Section number.
     * @param array $items Reviewed activity items.
     * @return int[] Course module IDs.
     */
    public static function create_items(
        \stdClass $course,
        int $section,
        array $items
    ): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');

        require_login($course);

        $context = \context_course::instance($course->id);

        require_capability(
            'moodle/course:manageactivities',
            $context
        );

        require_capability('local/coursestudio:use', $context);

        if ($course->id == SITEID) {
            throw new \InvalidArgumentException(
                get_string('legacy_select_a_regular_moodle_course', 'local_coursestudio')
            );
        }

        $sectioninfo = get_fast_modinfo($course)
            ->get_section_info($section, MUST_EXIST);

        if (!empty($sectioninfo->component)) {
            throw new \InvalidArgumentException(
                get_string('legacy_select_a_standard_course_section', 'local_coursestudio')
            );
        }

        $items = blueprint::activities($items);

        if (!$items) {
            throw new \InvalidArgumentException(
                get_string('legacy_select_at_least_one_activity', 'local_coursestudio')
            );
        }

        $catalog = activity_catalog::available(
            $context,
            $course
        );

        foreach ($items as $item) {
            $type = $item['activity'];

            if (
                !in_array($type, ['page', 'forum', 'label'], true)
                    || !isset($catalog[$type])
            ) {
                throw new \InvalidArgumentException(
                    get_string('legacy_this_activity_requires_moodle_setup', 'local_coursestudio')
                );
            }

            require_capability(
                'mod/' . $type . ':addinstance',
                $context
            );

            blueprint::text(
                $item['title'],
                254,
                get_string('validation_activity_title', 'local_coursestudio')
            );

            blueprint::text(
                $item['instructions'],
                3000,
                get_string('validation_activity_content', 'local_coursestudio')
            );
        }

        $lock = \core\lock\lock_config::get_lock_factory(
            'local_coursestudio'
        )->get_lock(
            'existing_course_' . $course->id,
            10
        );

        if (!$lock) {
            throw new \InvalidArgumentException(
                get_string('legacy_the_course_is_busy_try_again_shortly', 'local_coursestudio')
            );
        }

        $created = [];
        try {
            $transaction = $DB->start_delegated_transaction();

            try {
                foreach ($items as $item) {
                    $created[] = self::activity(
                        $course,
                        $section,
                        $item['activity'],
                        $item['title'],
                        $item['instructions'],
                        false
                    );
                }

                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
                throw $error;
            }
        } finally {
            $lock->release();
        }

        return $created;
    }

    /**
     * Create one standard Moodle module.
     *
     * @param \stdClass $course Course.
     * @param int $section Section number.
     * @param string $type Module code.
     * @param string $name Activity name.
     * @param string $text Learner-facing plain text.
     * @param bool $visible Visibility.
     * @return int Course module ID.
     */
    private static function activity(
        \stdClass $course,
        int $section,
        string $type,
        string $name,
        string $text,
        bool $visible = true
    ): int {
        global $DB;
        $module = $DB->get_record('modules', ['name' => $type, 'visible' => 1], '*', MUST_EXIST);
        $completion = empty($course->enablecompletion) ? COMPLETION_TRACKING_NONE : COMPLETION_TRACKING_MANUAL;
        $data = (object) [
            'course' => $course->id,
            'module' => $module->id,
            'modulename' => $type,
            'section' => $section,
            'name' => $name,
            'visible' => (int) $visible,
            'completion' => $completion,
            'introeditor' => [
                'text' => in_array($type, ['forum', 'label'], true) ? self::html($text) : '',
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ],
        ];
        if ($type === 'page') {
            $data->content = self::html($text);
            $data->contentformat = FORMAT_HTML;
            $data->display = RESOURCELIB_DISPLAY_OPEN;
            $data->printintro = 0;
            $data->printlastmodified = 0;
        } else if ($type === 'forum') {
            $data->type = 'general';
            $data->forcesubscribe = 0;
            $data->trackingtype = 1;
            $data->assessed = 0;
            $data->cmidnumber = '';
            $data->grade_forum = 0;
            $data->maxattachments = 0;
            $data->maxbytes = 0;
        }
        if ($type === 'label') {
            $data->completion = COMPLETION_TRACKING_NONE;
        }
        $created = create_module($data);
        return (int) $created->coursemodule;
    }

    /**
     * Escape plain text and wrap it in HTML for Moodle content fields.
     *
     * @param string $text Plain text.
     * @return string Safe HTML.
     */
    private static function html(string $text): string {
        return $text === '' ? '' : '<p>' . nl2br(s($text), false) . '</p>';
    }
}
