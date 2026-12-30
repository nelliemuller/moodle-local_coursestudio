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

namespace local_coursestudio\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_coursestudio\local\draft_store;

/**
 * Privacy API implementation for private teacher drafts.
 */
final class provider implements core_userlist_provider, metadata_provider, plugin_provider {
    /**
     * Describe data stored by the plugin.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_coursestudio_draft', [
            'id' => 'privacy:metadata:id',
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'sectionid' => 'privacy:metadata:sectionid',
            'revision' => 'privacy:metadata:revision',
            'draftdata' => 'privacy:metadata:draftdata',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:drafts');
        $collection->add_subsystem_link('core_ai', [
            'userid' => 'privacy:metadata:userid',
            'contextid' => 'privacy:metadata:aicontext',
            'prompt' => 'privacy:metadata:aiprompt',
            'generatedcontent' => 'privacy:metadata:airesponse',
        ], 'privacy:metadata:ai');
        return $collection;
    }

    /**
     * Find course contexts containing a user's drafts.
     *
     * @param int $userid User ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            'SELECT DISTINCT ctx.id
               FROM {context} ctx
               JOIN {local_coursestudio_draft} d ON d.courseid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND d.userid = :userid',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        return $list;
    }

    /**
     * Export all approved drafts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_COURSE) {
                continue;
            }
            $records = $DB->get_records(draft_store::TABLE, [
                'courseid' => $context->instanceid,
                'userid' => $contextlist->get_user()->id,
            ]);
            foreach ($records as $record) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_coursestudio'), (string) $record->sectionid],
                    (object) [
                        'id' => $record->id,
                        'courseid' => $record->courseid,
                        'userid' => $record->userid,
                        'sectionid' => $record->sectionid,
                        'revision' => $record->revision,
                        'draft' => json_decode($record->draftdata),
                        'timemodified' => \core_privacy\local\request\transform::datetime($record->timemodified),
                    ]
                );
            }
        }
    }

    /**
     * Delete all drafts in an approved course context.
     *
     * @param \context $context Context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel === CONTEXT_COURSE) {
            $DB->delete_records(draft_store::TABLE, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Delete one user's drafts in approved course contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_COURSE) {
                $DB->delete_records(draft_store::TABLE, [
                    'courseid' => $context->instanceid,
                    'userid' => $contextlist->get_user()->id,
                ]);
            }
        }
    }

    /**
     * Find people with data in one course context.
     *
     * @param userlist $userlist User list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel === CONTEXT_COURSE) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_coursestudio_draft} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Delete approved users' drafts in a course.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select(draft_store::TABLE, "courseid = :courseid AND userid $insql", $params);
    }
}
