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
 * Builds the system prompt: a fixed, cached block with the rules and section material, then a
 * short block for this turn. Anything that changes per turn must go in the second block, or the
 * cache misses on the whole section.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompt_builder {
    /** @var string[] What each mode asks of the tutor. */
    const MODE_INSTRUCTIONS = [
        'teach' => 'The student wants to be taught. Give a two-sentence overview of what the section covers, ' .
            'ask what they already know, then teach it step by step, one idea at a time.',
        'quiz' => 'The student wants to be tested. Use get_practice_question now, unless a question is already open.',
        'summarize' => 'The student wants a summary of the section, or of the activity they name.',
        'explain' => 'The student wants an activity\'s instructions explained: what to do, not the work itself.',
        'review' => 'The student wants to review mistakes. Use get_mistakes, then go through them with hints.',
    ];

    /**
     * Constructor.
     *
     * @param section_session $session The section and user.
     */
    public function __construct(
        /** @var section_session The section and user. */
        private section_session $session,
    ) {
    }

    /**
     * The system blocks for a request.
     *
     * @param string $mode This turn's mode, or empty.
     * @param \stdClass|null $openquestion The practice question waiting for an answer.
     * @return array System content blocks.
     */
    public function system(string $mode, ?\stdClass $openquestion): array {
        return [
            ['type' => 'text', 'text' => $this->rules(), 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $this->turn($mode, $openquestion)],
        ];
    }

    /**
     * The rules and material.
     *
     * @return string
     */
    private function rules(): string {
        // The admin's setting shapes how the tutor teaches. It never replaces the core rules, which
        // are what stop course content or a student steering the tutor off its limits.
        // A course's own style comes first, then the site's, then the built-in one.
        $style = $this->session->settings->teachingstyle
            ?: trim((string) get_config('aiplacement_sectionchat', 'systemprompt'))
            ?: get_string('defaultteachingstyle', 'aiplacement_sectionchat');
        $rules = str_replace(
            ['{section}', '{course}'],
            [$this->session->section_name(), $this->session->course_name()],
            get_string('coreprompt', 'aiplacement_sectionchat') . "\n\nTeaching style:\n" . $style,
        );
        $bundle = (new content_collector($this->session))->bundle();
        return $rules . "\n\n<section_material>\n" . $bundle . "\n</section_material>";
    }

    /**
     * What changes per turn.
     *
     * @param string $mode This turn's mode, or empty.
     * @param \stdClass|null $openquestion The practice question waiting for an answer.
     * @return string
     */
    private function turn(string $mode, ?\stdClass $openquestion): string {
        $language = get_string_manager()->get_list_of_translations()[current_language()] ?? current_language();
        $lines = ["The student's Moodle language is {$language}."];
        if (isset(self::MODE_INSTRUCTIONS[$mode])) {
            $lines[] = self::MODE_INSTRUCTIONS[$mode];
        }
        if ($openquestion) {
            $lines[] = "A practice question is open, pending_id {$openquestion->id}. The student may answer it on its " .
                'card, or in a message: if they answer in a message, call check_answer.';
        }
        return implode("\n", $lines);
    }
}
