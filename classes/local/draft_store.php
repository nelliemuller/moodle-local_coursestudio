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

namespace local_coursestudio\local;

use local_coursestudio\blueprint;

defined('MOODLE_INTERNAL') || die();

/**
 * Persistent, private section drafts. Callers must check course access.
 */
final class draft_store {
    /** @var string Database table for stored drafts. */
    public const TABLE = 'local_coursestudio_draft';

    /**
     * Return default state, without writing to the database.
     *
     * @param string $subject Section name.
     * @param string $description Section summary.
     * @return array
     */
    public static function initial(string $subject = '', string $description = ''): array {
        return [
            'subject' => $subject,
            'description' => $description,
            'brief' => '',
            'activities' => [],
            'resources' => [],
            'items' => [],
            'history' => [],
        ];
    }

    /**
     * Get the current author's saved state for a stable section ID.
     *
     * @param int $userid Author.
     * @param int $courseid Course.
     * @param int $sectionid Section record ID.
     * @return array
     */
    public static function load(int $userid, int $courseid, int $sectionid): array {
        global $DB;
        $record = $DB->get_record(self::TABLE, [
            'userid' => $userid,
            'courseid' => $courseid,
            'sectionid' => $sectionid,
        ]);
        if (!$record) {
            return ['revision' => 0, 'data' => self::initial()];
        }
        return [
            'revision' => (int) $record->revision,
            'data' => json_decode($record->draftdata, true, 64, JSON_THROW_ON_ERROR) + self::initial(),
        ];
    }

    /**
     * Acquire an author-section lock shared by all authoring operations.
     *
     * @param int $userid Author.
     * @param int $courseid Course.
     * @param int $sectionid Section record ID.
     * @return \core\lock\lock
     */
    public static function lock(int $userid, int $courseid, int $sectionid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('local_coursestudio')
            ->get_lock("draft_{$userid}_{$courseid}_{$sectionid}", 10);
        if (!$lock) {
            throw new \moodle_exception('draftbusy', 'local_coursestudio');
        }
        return $lock;
    }

    /**
     * Persist state. Caller must hold the author-section lock.
     *
     * @param int $userid Author.
     * @param int $courseid Course.
     * @param int $sectionid Section record ID.
     * @param int $revision Expected saved revision.
     * @param array $state Draft and immutable history.
     * @return int New revision.
     */
    public static function save(int $userid, int $courseid, int $sectionid, int $revision, array $state): int {
        global $DB;
        $conditions = ['userid' => $userid, 'courseid' => $courseid, 'sectionid' => $sectionid];
        $record = $DB->get_record(self::TABLE, $conditions);
        if (($record ? (int) $record->revision : 0) !== $revision) {
            throw new \moodle_exception('staledraft', 'local_coursestudio');
        }
        $next = $revision + 1;
        $record = (object) ($conditions + [
            'revision' => $next,
            'draftdata' => json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ] + ($record ? ['id' => $record->id] : []));
        if ($revision) {
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
        return $next;
    }

    /**
     * Import optional activity plans created by the course wizard or older releases.
     *
     * @param int $userid Author.
     * @param \stdClass $course Course.
     * @param array $plan Activity items by section number.
     * @return void
     */
    public static function import_plan(int $userid, \stdClass $course, array $plan): void {
        $sections = get_fast_modinfo($course)->get_section_info_all();
        foreach ($plan as $number => $items) {
            if (!isset($sections[$number]) || !empty($sections[$number]->component)) {
                continue;
            }
            $section = $sections[$number];
            if (isset($items['activity'])) {
                $items = [$items];
            }
            if (!is_array($items)) {
                continue;
            }
            $lock = self::lock($userid, $course->id, $section->id);
            try {
                $saved = self::load($userid, $course->id, $section->id);
                $state = $saved['data'];
                if (!$saved['revision']) {
                    $state = self::initial(
                        get_section_name($course, $section),
                        \core_text::substr(trim(strip_tags($section->summary ?? '')), 0, 6000)
                    );
                }
                // Older plans may contain more than one batch. Preserve every valid item as pending.
                foreach (array_values($items) as $index => $item) {
                    $validated = blueprint::activities([$item]);
                    if (!$validated) {
                        continue;
                    }
                    $sourceid = hash('sha256', json_encode([$index, $validated[0]], JSON_THROW_ON_ERROR));
                    $entry = $validated[0] + ['status' => 'pending', 'cmid' => 0, 'sourceid' => $sourceid];
                    // Repeated imports of the old session must not duplicate an item.
                    if (!in_array($sourceid, array_column($state['history'], 'sourceid'), true)) {
                        $state['history'][] = $entry;
                    }
                }
                self::save($userid, $course->id, $section->id, $saved['revision'], $state);
            } finally {
                $lock->release();
            }
        }
    }
}
