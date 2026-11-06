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

namespace aiplacement_sectionchat\task;

use aiplacement_sectionchat\local\data_manager;

/**
 * Deletes tutor messages past the retention period, and practice questions nobody answered.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_messages extends \core\task\scheduled_task {
    /** @var int How long an unanswered practice question stays open. */
    const UNANSWERED_SECONDS = 7 * DAYSECS;

    #[\Override]
    public function get_name(): string {
        return get_string('task_cleanup', 'aiplacement_sectionchat');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        data_manager::delete_practice($DB->get_records_select(
            data_manager::PENDING,
            'answered = 0 AND timecreated < ?',
            [time() - self::UNANSWERED_SECONDS],
            '',
            'id, questionusageid',
        ));

        $days = (int) get_config('aiplacement_sectionchat', 'retentiondays');
        if ($days <= 0) {
            return;
        }
        $before = time() - $days * DAYSECS;
        $DB->delete_records_select(data_manager::MSG, 'timecreated < ?', [$before]);
        $DB->delete_records_select(
            data_manager::CONV,
            'timemodified < ? AND id NOT IN (SELECT convid FROM {' . data_manager::MSG . '})',
            [$before],
        );
        data_manager::delete_practice($DB->get_records_select(
            data_manager::PENDING,
            'answered = 1 AND timeanswered < ?',
            [$before],
            '',
            'id, questionusageid',
        ));
    }
}
