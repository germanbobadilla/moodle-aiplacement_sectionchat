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
 * Grades an answer the student typed in the chat instead of on the card.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_answer extends tool_base {
    #[\Override]
    protected function description(): string {
        return 'Grade the student\'s answer to the open practice question. Use it when they answer in a message; ' .
            'answers on the card are graded for you. Pass their words as written: option letters, separated by ' .
            'commas if several, or their typed answer. Each question can be graded once.';
    }

    #[\Override]
    protected function properties(): array {
        return [
            'pending_id' => ['type' => 'integer', 'description' => 'The open question\'s pending_id'],
            'response' => ['type' => 'string', 'description' => 'The student\'s answer'],
        ];
    }

    #[\Override]
    protected function required(): array {
        return ['pending_id', 'response'];
    }

    #[\Override]
    public function execute(array $input): array|string {
        $result = $this->practice->answer((int) ($input['pending_id'] ?? 0), (string) ($input['response'] ?? ''));
        return ['outcome' => $result['outcome'], 'feedback' => $result['feedback']];
    }
}
