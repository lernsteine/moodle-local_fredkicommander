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

namespace local_fredkicommander\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the stored and transmitted data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_fredkicommander_log', [
            'userid' => 'privacy:metadata:log:userid',
            'tool' => 'privacy:metadata:log:tool',
            'args' => 'privacy:metadata:log:args',
            'summary' => 'privacy:metadata:log:summary',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_database_table('local_fredkicommander_conv', [
            'userid' => 'privacy:metadata:conv:userid',
            'title' => 'privacy:metadata:conv:title',
            'data' => 'privacy:metadata:conv:data',
            'timemodified' => 'privacy:metadata:conv:timemodified',
        ], 'privacy:metadata:conv');
        $collection->add_database_table('local_fredkicommander_job', [
            'userid' => 'privacy:metadata:job:userid',
            'document' => 'privacy:metadata:job:document',
            'focus' => 'privacy:metadata:job:focus',
            'timecreated' => 'privacy:metadata:job:timecreated',
        ], 'privacy:metadata:job');
        $collection->add_external_location_link('fredki', [
            'message' => 'privacy:metadata:fredki:message',
            'history' => 'privacy:metadata:fredki:history',
            'moodledata' => 'privacy:metadata:fredki:moodledata',
            'document' => 'privacy:metadata:fredki:document',
        ], 'privacy:metadata:fredki');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:chatimage');
        $collection->add_external_location_link('vision', [
            'image' => 'privacy:metadata:vision:image',
        ], 'privacy:metadata:vision');
        $collection->add_external_location_link('openverse', [
            'query' => 'privacy:metadata:openverse:query',
        ], 'privacy:metadata:openverse');
        $collection->add_external_location_link('wikimedia', [
            'query' => 'privacy:metadata:wikimedia:query',
        ], 'privacy:metadata:wikimedia');
        return $collection;
    }

    /**
     * Contexts with data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            'SELECT DISTINCT contextid FROM {local_fredkicommander_log} WHERE userid = :userid',
            ['userid' => $userid]
        );
        $contextlist->add_from_sql(
            'SELECT DISTINCT contextid FROM {local_fredkicommander_conv} WHERE userid = :userid',
            ['userid' => $userid]
        );
        $contextlist->add_from_sql(
            'SELECT DISTINCT contextid FROM {local_fredkicommander_job} WHERE userid = :userid',
            ['userid' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT DISTINCT contextid FROM {files}
              WHERE component = 'local_fredkicommander' AND filearea = :area AND userid = :userid",
            ['area' => \local_fredkicommander\images::AREA, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_fredkicommander_log} WHERE contextid = :contextid',
            ['contextid' => $userlist->get_context()->id]
        );
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_fredkicommander_conv} WHERE contextid = :contextid',
            ['contextid' => $userlist->get_context()->id]
        );
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_fredkicommander_job} WHERE contextid = :contextid',
            ['contextid' => $userlist->get_context()->id]
        );
        $userlist->add_from_sql(
            'userid',
            "SELECT userid FROM {files}
              WHERE component = 'local_fredkicommander' AND filearea = :area AND contextid = :contextid",
            ['area' => \local_fredkicommander\images::AREA, 'contextid' => $userlist->get_context()->id]
        );
    }

    /**
     * Exports the data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $params = ['userid' => $userid, 'contextid' => $context->id];
            $data = [];
            foreach ($DB->get_records('local_fredkicommander_log', $params, 'id') as $r) {
                $data[] = ['tool' => $r->tool, 'args' => $r->args, 'summary' => $r->summary, 'status' => $r->status,
                    'error' => $r->error, 'timecreated' => transform::datetime($r->timecreated)];
            }
            $chats = [];
            foreach ($DB->get_records('local_fredkicommander_conv', $params, 'id') as $r) {
                $chats[] = ['title' => $r->title, 'data' => $r->data, 'timecreated' => transform::datetime($r->timecreated),
                    'timemodified' => transform::datetime($r->timemodified)];
            }
            $jobs = [];
            foreach ($DB->get_records('local_fredkicommander_job', $params, 'id') as $r) {
                $jobs[] = ['cmid' => $r->cmid, 'total' => $r->total, 'done' => $r->done, 'status' => $r->status,
                    'focus' => $r->focus, 'document' => $r->document, 'timecreated' => transform::datetime($r->timecreated)];
            }
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $userid) {
                writer::with_context($context)->export_area_files(
                    [get_string('pluginname', 'local_fredkicommander')],
                    'local_fredkicommander',
                    \local_fredkicommander\images::AREA,
                    0
                );
            }
            if (!$data && !$chats && !$jobs) {
                continue;
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_fredkicommander')],
                (object)['changes' => $data, 'conversations' => $chats, 'questionjobs' => $jobs]
            );
        }
    }

    /**
     * Deletes all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $DB->delete_records('local_fredkicommander_log', ['contextid' => $context->id]);
        $DB->delete_records('local_fredkicommander_conv', ['contextid' => $context->id]);
        $DB->delete_records('local_fredkicommander_job', ['contextid' => $context->id]);
        get_file_storage()->delete_area_files($context->id, 'local_fredkicommander', \local_fredkicommander\images::AREA);
    }

    /**
     * Deletes data of one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $DB->delete_records('local_fredkicommander_log', ['userid' => $userid, 'contextid' => $context->id]);
            $DB->delete_records('local_fredkicommander_conv', ['userid' => $userid, 'contextid' => $context->id]);
            $DB->delete_records('local_fredkicommander_job', ['userid' => $userid, 'contextid' => $context->id]);
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $userid) {
                get_file_storage()->delete_area_files($context->id, 'local_fredkicommander', \local_fredkicommander\images::AREA);
            }
        }
    }

    /**
     * Deletes data of several users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['contextid'] = $context->id;
        $DB->delete_records_select('local_fredkicommander_log', "contextid = :contextid AND userid $insql", $params);
        $DB->delete_records_select('local_fredkicommander_conv', "contextid = :contextid AND userid $insql", $params);
        $DB->delete_records_select('local_fredkicommander_job', "contextid = :contextid AND userid $insql", $params);
        if ($context->contextlevel == CONTEXT_USER && in_array($context->instanceid, $userlist->get_userids())) {
            get_file_storage()->delete_area_files($context->id, 'local_fredkicommander', \local_fredkicommander\images::AREA);
        }
    }
}
