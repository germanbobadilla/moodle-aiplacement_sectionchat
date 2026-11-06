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

namespace aiplacement_sectionchat\local\tools;

use aiplacement_sectionchat\local\data_manager;

/**
 * Saves the tutor's estimate of the student's progress on a topic.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_mastery extends tool_base {
    #[\Override]
    protected function description(): string {
        return 'Save your estimate of how well the student knows a topic of this section, once you have evidence ' .
            'from their answers. Teachers see this as progress. It is not a grade.';
    }

    #[\Override]
    protected function properties(): array {
        return [
            'topic' => ['type' => 'string', 'description' => 'A short topic name'],
            'level' => ['type' => 'integer', 'description' => 'From 0 (not at all) to 100 (fully)'],
        ];
    }

    #[\Override]
    protected function required(): array {
        return ['topic', 'level'];
    }

    #[\Override]
    public function execute(array $input): array|string {
        global $DB;
        $topic = \core_text::substr(trim(clean_param((string) ($input['topic'] ?? ''), PARAM_TEXT)), 0, 255);
        if ($topic === '') {
            throw new \moodle_exception('error_invalidresponse', 'aiplacement_sectionchat');
        }
        $level = max(0, min(100, (int) ($input['level'] ?? 0)));
        $keys = ['userid' => $this->session->userid, 'sectionid' => $this->session->section->id, 'topic' => $topic];
        $record = $DB->get_record(data_manager::MASTERY, $keys);
        if ($record) {
            $DB->update_record(data_manager::MASTERY, (object) ['id' => $record->id, 'level' => $level, 'timemodified' => time()]);
        } else {
            $DB->insert_record(data_manager::MASTERY, (object) ($keys + [
                'courseid' => $this->session->course->id,
                'level' => $level,
                'timemodified' => time(),
            ]));
        }
        return ['saved' => true];
    }
}
