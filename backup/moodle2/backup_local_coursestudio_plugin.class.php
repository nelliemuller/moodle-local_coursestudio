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
 * Include personal authoring drafts only in authorised, non-anonymised user-data backups.
 */
class backup_local_coursestudio_plugin extends backup_local_plugin {
    /**
     * Attach private draft data to its source course section.
     *
     * @return backup_plugin_element|null
     */
    protected function define_section_plugin_structure() {
        if (!$this->get_setting_value('users') || !$this->get_setting_value('userinfo') ||
                $this->get_setting_value('anonymize')) {
            return null;
        }
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $draft = new backup_nested_element('draft', ['id'], ['userid', 'draftdata', 'timemodified']);
        $wrapper->add_child($draft);
        $draft->set_source_table('local_coursestudio_draft', [
            'courseid' => backup::VAR_COURSEID,
            'sectionid' => backup::VAR_SECTIONID,
        ]);
        $draft->annotate_ids('user', 'userid');
        return $plugin;
    }
}
