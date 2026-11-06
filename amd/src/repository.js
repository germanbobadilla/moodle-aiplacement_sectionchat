// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The tutor's web service calls.
 *
 * @module     aiplacement_sectionchat/repository
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

const call = (methodname, args) => Ajax.call([{methodname, args}])[0];

export const sendMessage = (courseid, sectionid, message, mode) =>
    call('aiplacement_sectionchat_send_message', {courseid, sectionid, message, mode});

export const answerQuestion = (courseid, sectionid, pendingid, response) =>
    call('aiplacement_sectionchat_answer_question', {courseid, sectionid, pendingid, response});

export const getHistory = (courseid, sectionid) =>
    call('aiplacement_sectionchat_get_history', {courseid, sectionid});

export const clearHistory = (courseid, sectionid) =>
    call('aiplacement_sectionchat_clear_history', {courseid, sectionid});
