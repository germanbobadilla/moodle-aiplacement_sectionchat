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

namespace aiplacement_sectionchat\local;

/**
 * Deletes tutor data, including the question usages behind practice questions.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_manager {
    /** @var string */
    const CONV = 'aiplacement_sectionchat_conv';
    /** @var string */
    const MSG = 'aiplacement_sectionchat_msg';
    /** @var string */
    const PENDING = 'aiplacement_sectionchat_pending';
    /** @var string */
    const MASTERY = 'aiplacement_sectionchat_mastery';

    /**
     * Delete conversations, practice questions and mastery matching a condition.
     *
     * @param array $conditions Any of userid, courseid, sectionid.
     */
    public static function delete(array $conditions): void {
        global $DB;
        foreach ($DB->get_fieldset(self::CONV, 'id', $conditions) as $convid) {
            $DB->delete_records(self::MSG, ['convid' => $convid]);
        }
        $DB->delete_records(self::CONV, $conditions);
        self::delete_practice($DB->get_records(self::PENDING, $conditions, '', 'id, questionusageid'));
        $DB->delete_records(self::MASTERY, $conditions);
    }

    /**
     * Delete practice question records and their usages.
     *
     * @param \stdClass[] $records Records with id and questionusageid.
     */
    public static function delete_practice(array $records): void {
        global $DB;
        practice::load_engine();
        foreach ($records as $record) {
            \question_engine::delete_questions_usage_by_activity($record->questionusageid);
            $DB->delete_records(self::PENDING, ['id' => $record->id]);
        }
    }
}
