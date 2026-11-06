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

use aiplacement_sectionchat\local\practice;
use aiplacement_sectionchat\local\section_session;

/**
 * A tool Claude can call. Tools run on the server with the student's own access: anything that
 * takes an id checks it against the section and the user, so a bad call only gets an error.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class tool_base {
    /**
     * Constructor.
     *
     * @param section_session $session The section and user.
     * @param practice $practice Practice questions for this section.
     */
    public function __construct(
        /** @var section_session The section and user. */
        protected section_session $session,
        /** @var practice Practice questions for this section. */
        protected practice $practice,
    ) {
    }

    /**
     * The tools a course's settings allow, in a fixed order so the prompt cache holds.
     *
     * @param section_session $session The section and user.
     * @param practice $practice Practice questions for this section.
     * @return tool_base[] Keyed by tool name.
     */
    public static function for_session(section_session $session, practice $practice): array {
        $classes = [list_activities::class, get_activity_content::class, record_mastery::class];
        if ($session->settings->allows('quiz')) {
            $classes[] = get_practice_question::class;
            $classes[] = check_answer::class;
        }
        if ($session->settings->allows('review')) {
            $classes[] = get_mistakes::class;
        }
        $tools = [];
        foreach ($classes as $class) {
            $tool = new $class($session, $practice);
            $tools[$tool->name()] = $tool;
        }
        return $tools;
    }

    /**
     * The tool's name.
     *
     * @return string
     */
    public function name(): string {
        return substr(strrchr(static::class, '\\'), 1);
    }

    /**
     * What the tool does, for Claude.
     *
     * @return string
     */
    abstract protected function description(): string;

    /**
     * The tool's parameters as JSON schema properties.
     *
     * @return array
     */
    protected function properties(): array {
        return [];
    }

    /**
     * Required parameter names.
     *
     * @return string[]
     */
    protected function required(): array {
        return [];
    }

    /**
     * The tool definition for the API.
     *
     * @return array
     */
    public function definition(): array {
        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'input_schema' => [
                'type' => 'object',
                'properties' => (object) $this->properties(),
                'required' => $this->required(),
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * Run the tool.
     *
     * @param array $input The tool input.
     * @return array|string JSON-able data, or tool result content blocks under the key 'blocks'.
     * @throws \moodle_exception With a message Claude can act on.
     */
    abstract public function execute(array $input): array|string;
}
