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

use aiplacement_sectionchat\local\content_collector;

/**
 * Reads one activity in full, including PDF files.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_activity_content extends tool_base {
    #[\Override]
    protected function description(): string {
        return 'Read one activity of this section in full. Use it for PDFs and for anything cut from the section ' .
            'material. Quiz questions are not available here.';
    }

    #[\Override]
    protected function properties(): array {
        return ['cmid' => ['type' => 'integer', 'description' => 'The activity id from the material or list_activities']];
    }

    #[\Override]
    protected function required(): array {
        return ['cmid'];
    }

    #[\Override]
    public function execute(array $input): array|string {
        $cm = $this->session->get_cm((int) ($input['cmid'] ?? 0));
        return ['blocks' => (new content_collector($this->session))->activity_blocks($cm)];
    }
}
