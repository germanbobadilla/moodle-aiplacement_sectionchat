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

namespace aiplacement_sectionchat\external;

use aiplacement_sectionchat\local\conversation;
use aiplacement_sectionchat\local\section_session;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Answer a practice question from its card.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_question extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course'),
            'sectionid' => new external_value(PARAM_INT, 'The section id'),
            'pendingid' => new external_value(PARAM_INT, 'The practice question'),
            'response' => new external_value(PARAM_RAW, 'Option letters separated by commas, or typed text'),
        ]);
    }

    /**
     * Grade the answer.
     *
     * @param int $courseid The course.
     * @param int $sectionid The section id.
     * @param int $pendingid The practice question.
     * @param string $response The answer.
     * @return array
     */
    public static function execute(int $courseid, int $sectionid, int $pendingid, string $response): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'sectionid', 'pendingid', 'response'));
        self::validate_context(\context_course::instance($params['courseid']));
        $session = section_session::open($params['courseid'], $params['sectionid']);
        return ['items' => (new conversation($session))->answer($params['pendingid'], $params['response'])];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return chat_response::structure();
    }
}
