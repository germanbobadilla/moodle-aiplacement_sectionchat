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
 * A course's tutor settings.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use aiplacement_sectionchat\form\course_settings_form;
use aiplacement_sectionchat\local\course_settings;
use aiplacement_sectionchat\placement;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('aiplacement/sectionchat:manage', $context);

$url = new moodle_url('/ai/placement/sectionchat/coursesettings.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$title = get_string('coursesettings', 'aiplacement_sectionchat');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$settings = course_settings::load($courseid);
$canapprove = has_capability('aiplacement/sectionchat:approve', context_system::instance());
$form = new course_settings_form($url, ['course' => $course, 'canapprove' => $canapprove, 'approved' => $settings->approved]);
$data = (object) [
    'id' => $courseid,
    'criteria' => array_fill_keys(course_settings::CRITERIA, (int) $settings->approved),
    'enabled' => (int) $settings->enabled,
    'teachingstyle' => $settings->teachingstyle,
    'sections' => $settings->sections,
    'modes' => array_fill_keys($settings->modes, 1),
    'quizzes' => array_fill_keys($settings->quizzes, 1),
];
$form->set_data($data);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $courseid]));
}
if ($submitted = $form->get_data()) {
    $approved = $settings->approved;
    if ($canapprove) {
        $ticked = array_keys(array_filter($submitted->criteria ?? []));
        $approved = !array_diff(course_settings::CRITERIA, $ticked);
        course_settings::set_approved($courseid, $approved);
    }
    course_settings::save(
        $courseid,
        $approved ? (bool) $submitted->enabled : $settings->enabled,
        array_keys(array_filter($submitted->modes ?? [])),
        $submitted->sections ?? [],
        array_keys(array_filter($submitted->quizzes ?? [])),
        (string) ($submitted->teachingstyle ?? ''),
    );
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if (!placement::is_enabled_on_site()) {
    echo $OUTPUT->notification(get_string('course_sitedisabled', 'aiplacement_sectionchat'), 'warning');
}
if (!$settings->approved) {
    $notice = $canapprove ? 'approval_needed_admin' : 'approval_needed';
    echo $OUTPUT->notification(get_string($notice, 'aiplacement_sectionchat'), 'info');
}
if (has_capability('aiplacement/sectionchat:viewlogs', $context)) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/ai/placement/sectionchat/logs.php', ['id' => $courseid]),
        get_string('logs', 'aiplacement_sectionchat'),
        ['class' => 'btn btn-secondary'],
    ), 'mb-3');
}
$form->display();
echo $OUTPUT->footer();
