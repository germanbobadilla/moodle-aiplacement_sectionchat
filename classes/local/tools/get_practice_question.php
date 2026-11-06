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
 * Gets a real question from a quiz the teacher released for practice.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_practice_question extends tool_base {
    #[\Override]
    protected function description(): string {
        return 'Show the student one practice question from this section\'s quizzes, as a card they answer in the ' .
            'chat. It never counts towards a grade. You get the question but not its answer. The card shows the ' .
            'question and options, so never write them in your reply: say a few words at most, then stop and wait.';
    }

    #[\Override]
    protected function properties(): array {
        return [
            'quizcmid' => ['type' => 'integer', 'description' => 'Only use this quiz (an activity id)'],
            'topic' => ['type' => 'string', 'description' => 'A word or phrase to prefer in the question'],
        ];
    }

    #[\Override]
    public function execute(array $input): array|string {
        $card = $this->practice->ask(
            empty($input['quizcmid']) ? null : (int) $input['quizcmid'],
            empty($input['topic']) ? null : (string) $input['topic'],
        );
        if (!$card) {
            return ['available' => false, 'note' => 'No practice questions are available in this section. You may ask ' .
                'your own questions from the material, but say they are informal and not from the quiz.'];
        }
        return [
            'available' => true,
            'note' => 'The student already sees this question and its options on a card with an answer button.',
            'pending_id' => $card['pendingid'],
            'question' => $card['text'],
            'options' => array_map(fn($option) => $option['label'] . ': ' . $option['text'], $card['options']),
        ];
    }
}
