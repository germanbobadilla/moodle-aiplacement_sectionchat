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

namespace aiplacement_sectionchat;

use aiplacement_sectionchat\local\course_settings;
use GuzzleHttp\Psr7\Response;

/**
 * A course with the tutor on, and a stand-in for the Claude API.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait tutor_fixture {
    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var \stdClass The student. */
    protected \stdClass $student;

    /** @var \section_info Section 1. */
    protected \section_info $section;

    /** @var \section_info Section 2. */
    protected \section_info $other;

    /** @var \stdClass The quiz in section 1. */
    protected \stdClass $quiz;

    /** @var array Requests sent to the API. */
    protected array $requests = [];

    /** @var \GuzzleHttp\Handler\MockHandler The API's queued responses. */
    protected \GuzzleHttp\Handler\MockHandler $api;

    /**
     * Set up the course, as the student.
     *
     * @param string[] $questions Question types for the quiz.
     */
    protected function make_course(array $questions = ['multichoice']): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        \core\plugininfo\aiplacement::enable_plugin('sectionchat', 1);
        set_config('apikey', 'test-key', 'aiplacement_sectionchat');
        $this->course = $generator->create_course(['numsections' => 2, 'enablecompletion' => 0]);
        $this->student = $generator->create_and_enrol($this->course, 'student');

        $quizgenerator = $generator->get_plugin_generator('mod_quiz');
        $this->quiz = $quizgenerator->create_instance(['course' => $this->course->id, 'section' => 1, 'name' => 'Practice quiz']);
        $qgenerator = $generator->get_plugin_generator('core_question');
        $category = $qgenerator->create_question_category();
        $which = ['multichoice' => 'one_of_four', 'truefalse' => 'true', 'shortanswer' => 'frogtoad', 'numerical' => 'pi'];
        foreach ($questions as $type) {
            $question = $qgenerator->create_question($type, $which[$type], ['category' => $category->id]);
            quiz_add_quiz_question($question->id, $this->quiz);
        }

        course_settings::save($this->course->id, true, course_settings::MODES, [], [$this->quiz->cmid]);
        course_settings::set_approved($this->course->id, true);
        $modinfo = get_fast_modinfo($this->course);
        $this->section = $modinfo->get_section_info(1);
        $this->other = $modinfo->get_section_info(2);

        $this->setUser($this->student);
        \core_ai\manager::user_policy_accepted($this->student->id, \context_course::instance($this->course->id)->id);
        $this->api = $this->get_mocked_http_client($this->requests)['mock'];
    }

    /**
     * Queue a reply from the API.
     *
     * @param array $content Content blocks.
     * @param string $stopreason The stop reason.
     */
    protected function queue_reply(array $content, string $stopreason = 'end_turn'): void {
        $this->api->append(new Response(200, [], json_encode([
            'content' => $content,
            'stop_reason' => $stopreason,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])));
    }

    /**
     * Queue a tool call from the API.
     *
     * @param string $name The tool.
     * @param array $input Its input.
     */
    protected function queue_tool(string $name, array $input = []): void {
        $this->queue_reply([
            ['type' => 'tool_use', 'id' => 'toolu_' . $name, 'name' => $name, 'input' => (object) $input],
        ], 'tool_use');
    }

    /**
     * The bodies of every request sent, decoded.
     *
     * @return array
     */
    protected function request_bodies(): array {
        return array_map(fn($entry) => json_decode((string) $entry['request']->getBody(), true), $this->requests);
    }
}
