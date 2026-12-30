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
 * Restore private drafts for mapped authors and sections without overwriting live work.
 */
class restore_local_coursestudio_plugin extends restore_local_plugin {
    /** @var array Draft records waiting for activity ID mappings. */
    private array $pending = [];

    /**
     * Describe the draft XML attached to a section.
     *
     * @return array
     */
    protected function define_section_plugin_structure() {
        return [new restore_path_element('coursestudio_draft', $this->get_pathfor('/draft'))];
    }

    /**
     * Queue only records belonging to a restored user and section.
     *
     * @param array $data Draft XML fields.
     */
    public function process_coursestudio_draft($data): void {
        if (!$this->get_setting_value('users') || !$this->get_setting_value('userinfo')) {
            return;
        }
        $data = (object) $data;
        $userid = (int) $this->get_mappingid('user', (int) $data->userid);
        $sectionid = (int) $this->get_task()->get_sectionid();
        if (!$userid || !$sectionid) {
            return;
        }
        $this->pending[] = [
            'userid' => $userid,
            'sectionid' => $sectionid,
            'draftdata' => (string) $data->draftdata,
        ];
    }

    /**
     * Restore after core has created and mapped all course activities.
     */
    public function after_restore_section(): void {
        global $DB;
        $courseid = (int) $this->get_task()->get_courseid();
        foreach ($this->pending as $record) {
            $userid = $record['userid'];
            $sectionid = $record['sectionid'];
            if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0]) ||
                    !$DB->record_exists('course_sections', ['id' => $sectionid, 'course' => $courseid])) {
                continue;
            }
            try {
                $state = \local_coursestudio\local\restore_draft::decode(
                    $record['draftdata'],
                    function (int $oldcmid, string $type) use ($DB, $courseid, $sectionid): int {
                        $newcmid = (int) $this->get_mappingid('course_module', $oldcmid);
                        if (!$newcmid) {
                            return 0;
                        }
                        $sql = 'SELECT cm.id FROM {course_modules} cm
                                  JOIN {modules} m ON m.id = cm.module
                                 WHERE cm.id = :id AND cm.course = :courseid
                                   AND cm.section = :sectionid AND m.name = :modname';
                        return (int) $DB->get_field_sql($sql, [
                            'id' => $newcmid, 'courseid' => $courseid, 'sectionid' => $sectionid, 'modname' => $type,
                        ]);
                    }
                );
            } catch (\JsonException | \InvalidArgumentException $exception) {
                // Do not insert an unvalidated or malformed draft from an uploaded backup.
                $this->get_task()->log(get_string('restoreinvaliddraft', 'local_coursestudio'), backup::LOG_WARNING);
                continue;
            }
            $lock = \local_coursestudio\local\draft_store::lock($userid, $courseid, $sectionid);
            try {
                $existing = \local_coursestudio\local\draft_store::load($userid, $courseid, $sectionid);
                if (!$existing['revision']) {
                    \local_coursestudio\local\draft_store::save($userid, $courseid, $sectionid, 0, $state);
                }
            } finally {
                $lock->release();
            }
        }
        $this->pending = [];
    }
}
