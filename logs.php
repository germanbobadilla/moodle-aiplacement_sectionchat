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
 * Teacher view of tutor conversations and progress.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use aiplacement_sectionchat\local\content_collector;
use aiplacement_sectionchat\local\data_manager;
use aiplacement_sectionchat\local\section_session;

$courseid = required_param('id', PARAM_INT);
$sectionid = optional_param('sectionid', 0, PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
$convid = optional_param('convid', 0, PARAM_INT);
$preview = optional_param('preview', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('aiplacement/sectionchat:viewlogs', $context);

$component = 'aiplacement_sectionchat';
$url = new moodle_url('/ai/placement/sectionchat/logs.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$title = get_string('logs', $component);
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$format = course_get_format($course);
$sectionnames = [];
foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
    $sectionnames[$section->id] = html_to_text($format->get_section_name($section), 0, false);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

if ($preview) {
    // What the tutor reads for this section, as the current teacher sees it.
    $session = section_session::open($courseid, $preview, false);
    echo $OUTPUT->heading(get_string('log_material', $component, s($sectionnames[$preview])), 3);
    echo html_writer::tag('pre', s((new content_collector($session))->bundle()), ['class' => 'border p-3']);
    echo html_writer::link($url, get_string('back'));
    echo $OUTPUT->footer();
    exit;
}

if ($convid) {
    $conv = $DB->get_record(data_manager::CONV, ['id' => $convid, 'courseid' => $courseid], '*', MUST_EXIST);
    $user = core_user::get_user($conv->userid, '*', MUST_EXIST);
    echo $OUTPUT->heading(s(fullname($user)) . ' — ' . s($sectionnames[$conv->sectionid] ?? ''), 3);
    foreach ($DB->get_records(data_manager::MSG, ['convid' => $convid], 'id ASC') as $message) {
        if ($message->role === 'tool') {
            $data = json_decode($message->content, true);
            $line = match ($data['kind']) {
                'call' => $data['tool'],
                'question' => $data['card']['text'],
                'result' => get_string('outcome_' . $data['result']['outcome'], $component),
            };
            echo html_writer::div(s($line), 'small text-muted mb-2');
        } else {
            echo html_writer::div(
                html_writer::tag('strong', s(get_string('role_' . $message->role, $component)) . ' · ' .
                    userdate($message->timecreated, get_string('strftimedatetimeshort', 'langconfig'))) .
                html_writer::div(nl2br(s($message->content))),
                'border-bottom py-2',
            );
        }
    }
    echo html_writer::div(html_writer::link($url, get_string('back')), 'mt-3');
    echo $OUTPUT->footer();
    exit;
}

// Filters.
echo html_writer::start_div('d-flex flex-wrap gap-3 mb-3');
echo $OUTPUT->single_select(new moodle_url($url, ['userid' => $userid]), 'sectionid', $sectionnames, $sectionid,
    ['' => get_string('course_allsections', $component)]);
$users = [];
foreach ($DB->get_records_sql(
    'SELECT DISTINCT u.id, ' . implode(', ', array_map(fn($f) => "u.$f", \core_user\fields::get_name_fields())) . '
       FROM {' . data_manager::CONV . '} c
       JOIN {user} u ON u.id = c.userid
      WHERE c.courseid = ?',
    [$courseid],
) as $record) {
    $users[$record->id] = fullname($record);
}
echo $OUTPUT->single_select(new moodle_url($url, ['sectionid' => $sectionid]), 'userid', $users, $userid,
    ['' => get_string('log_allusers', $component)]);
if ($sectionid) {
    echo html_writer::link(new moodle_url($url, ['preview' => $sectionid]), get_string('log_viewmaterial', $component),
        ['class' => 'btn btn-link']);
}
echo html_writer::end_div();

$conditions = ['courseid' => $courseid];
if ($sectionid) {
    $conditions['sectionid'] = $sectionid;
}
if ($userid) {
    $conditions['userid'] = $userid;
}

// Conversations.
echo $OUTPUT->heading(get_string('log_conversations', $component), 3);
$conversations = $DB->get_records(data_manager::CONV, $conditions, 'timemodified DESC', '*', 0, 200);
if ($conversations) {
    $table = new html_table();
    $table->head = [get_string('user'), get_string('section'), get_string('log_messages', $component), get_string('lastmodified')];
    foreach ($conversations as $conv) {
        $count = $DB->count_records(data_manager::MSG, ['convid' => $conv->id, 'role' => 'user']);
        $table->data[] = [
            html_writer::link(new moodle_url($url, ['convid' => $conv->id]), s($users[$conv->userid] ?? '')),
            s($sectionnames[$conv->sectionid] ?? ''),
            $count,
            userdate($conv->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('log_none', $component), 'info');
}

// Progress.
echo $OUTPUT->heading(get_string('log_mastery', $component), 3);
$mastery = $DB->get_records(data_manager::MASTERY, $conditions, 'sectionid, userid, topic', '*', 0, 500);
if ($mastery) {
    $table = new html_table();
    $table->head = [
        get_string('user'),
        get_string('section'),
        get_string('log_topic', $component),
        get_string('log_level', $component),
    ];
    foreach ($mastery as $record) {
        $table->data[] = [
            s($users[$record->userid] ?? ''),
            s($sectionnames[$record->sectionid] ?? ''),
            s($record->topic),
            $record->level . '%',
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('log_nomastery', $component), 'info');
}

echo $OUTPUT->footer();
