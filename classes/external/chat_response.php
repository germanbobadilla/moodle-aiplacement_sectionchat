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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * The shape every chat web service returns.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat_response {
    /**
     * Items added to the chat.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHA, 'user, assistant, question, result or error'),
                'html' => new external_value(PARAM_RAW, 'Cleaned HTML'),
                'outcome' => new external_value(PARAM_ALPHA, 'For a result: correct, partial or incorrect', VALUE_OPTIONAL),
                'question' => new external_single_structure([
                    'pendingid' => new external_value(PARAM_INT, 'Practice question id'),
                    'kind' => new external_value(PARAM_ALPHA, 'single, multiple or text'),
                    'text' => new external_value(PARAM_TEXT, 'Question text'),
                    'options' => new external_multiple_structure(new external_single_structure([
                        'value' => new external_value(PARAM_TEXT, 'What to send back'),
                        'label' => new external_value(PARAM_TEXT, 'Option letter'),
                        'text' => new external_value(PARAM_TEXT, 'Option text'),
                    ])),
                    'answered' => new external_value(PARAM_BOOL, 'Whether it can still be answered'),
                ], 'For a question: never includes answers', VALUE_OPTIONAL),
            ])),
        ]);
    }
}
