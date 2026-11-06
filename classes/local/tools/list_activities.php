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

/**
 * Lists the section's visible activities.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_activities extends tool_base {
    #[\Override]
    protected function description(): string {
        return 'List the activities in this section that the student can see, with their ids, names and types.';
    }

    #[\Override]
    public function execute(array $input): array|string {
        $activities = [];
        foreach ($this->session->visible_cms() as $cm) {
            $activities[] = ['id' => (int) $cm->id, 'name' => $cm->get_formatted_name(), 'type' => $cm->modname];
        }
        return ['activities' => $activities];
    }
}
