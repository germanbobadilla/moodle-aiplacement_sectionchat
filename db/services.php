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

/**
 * Web services the chat drawer calls.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'aiplacement_sectionchat_send_message' => [
        'classname' => 'aiplacement_sectionchat\external\send_message',
        'description' => 'Send a message to the section tutor and get its reply.',
        'type' => 'write',
        'capabilities' => 'aiplacement/sectionchat:use',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'aiplacement_sectionchat_answer_question' => [
        'classname' => 'aiplacement_sectionchat\external\answer_question',
        'description' => 'Grade a practice question on the server and get the tutor\'s feedback.',
        'type' => 'write',
        'capabilities' => 'aiplacement/sectionchat:use',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'aiplacement_sectionchat_get_history' => [
        'classname' => 'aiplacement_sectionchat\external\get_history',
        'description' => 'Get the user\'s conversation for a section.',
        'type' => 'read',
        'capabilities' => 'aiplacement/sectionchat:use',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'aiplacement_sectionchat_clear_history' => [
        'classname' => 'aiplacement_sectionchat\external\clear_history',
        'description' => 'Clear the user\'s conversation for a section.',
        'type' => 'write',
        'capabilities' => 'aiplacement/sectionchat:use',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
