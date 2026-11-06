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

namespace aiplacement_sectionchat\privacy;

use aiplacement_sectionchat\local\data_manager;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(data_manager::CONV, [
            'userid' => 'privacy:metadata:conv:userid',
            'sectionid' => 'privacy:metadata:conv:sectionid',
            'timecreated' => 'privacy:metadata:conv:timecreated',
            'timemodified' => 'privacy:metadata:conv:timemodified',
        ], 'privacy:metadata:conv');
        $collection->add_database_table(data_manager::MSG, [
            'role' => 'privacy:metadata:msg:role',
            'content' => 'privacy:metadata:msg:content',
            'timecreated' => 'privacy:metadata:msg:timecreated',
        ], 'privacy:metadata:msg');
        $collection->add_database_table(data_manager::PENDING, [
            'userid' => 'privacy:metadata:pending:userid',
            'questionid' => 'privacy:metadata:pending:questionid',
            'fraction' => 'privacy:metadata:pending:fraction',
            'response' => 'privacy:metadata:pending:response',
            'timeanswered' => 'privacy:metadata:pending:timeanswered',
        ], 'privacy:metadata:pending');
        $collection->add_database_table(data_manager::MASTERY, [
            'userid' => 'privacy:metadata:mastery:userid',
            'topic' => 'privacy:metadata:mastery:topic',
            'level' => 'privacy:metadata:mastery:level',
        ], 'privacy:metadata:mastery');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        $collection->add_external_location_link('anthropic', [
            'message' => 'privacy:metadata:anthropic:message',
            'content' => 'privacy:metadata:anthropic:content',
            'userhash' => 'privacy:metadata:anthropic:userhash',
        ], 'privacy:metadata:anthropic');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach ([data_manager::CONV, data_manager::PENDING, data_manager::MASTERY] as $table) {
            $contextlist->add_from_sql(
                'SELECT ctx.id
                   FROM {' . $table . '} t
                   JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                  WHERE t.userid = :userid',
                ['level' => CONTEXT_COURSE, 'userid' => $userid],
            );
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        foreach ([data_manager::CONV, data_manager::PENDING, data_manager::MASTERY] as $table) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {' . $table . '} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $keys = ['userid' => $userid, 'courseid' => $context->instanceid];
            $conversations = [];
            foreach ($DB->get_records(data_manager::CONV, $keys) as $conv) {
                $messages = [];
                foreach ($DB->get_records(data_manager::MSG, ['convid' => $conv->id], 'id ASC') as $message) {
                    $messages[] = [
                        'role' => $message->role,
                        'content' => $message->content,
                        'timecreated' => transform::datetime($message->timecreated),
                    ];
                }
                $conversations[] = ['sectionid' => $conv->sectionid, 'messages' => $messages];
            }
            $practice = [];
            foreach ($DB->get_records(data_manager::PENDING, $keys + ['answered' => 1]) as $record) {
                $practice[] = [
                    'sectionid' => $record->sectionid,
                    'questionid' => $record->questionid,
                    'response' => $record->response,
                    'fraction' => $record->fraction,
                    'timeanswered' => transform::datetime($record->timeanswered),
                ];
            }
            $mastery = [];
            foreach ($DB->get_records(data_manager::MASTERY, $keys) as $record) {
                $mastery[] = ['sectionid' => $record->sectionid, 'topic' => $record->topic, 'level' => $record->level];
            }
            if ($conversations || $practice || $mastery) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'aiplacement_sectionchat')],
                    (object) ['conversations' => $conversations, 'practice' => $practice, 'mastery' => $mastery],
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context->contextlevel == CONTEXT_COURSE) {
            data_manager::delete(['courseid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                data_manager::delete(['userid' => $contextlist->get_user()->id, 'courseid' => $context->instanceid]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            data_manager::delete(['userid' => $userid, 'courseid' => $context->instanceid]);
        }
    }
}
