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
 * Navigation callbacks.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the tutor's settings page to the course's More menu.
 *
 * @param navigation_node $navigation The course node.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 */
function aiplacement_sectionchat_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context_course $context,
): void {
    if ($course->id == SITEID || !\aiplacement_sectionchat\placement::is_enabled_on_site()) {
        return;
    }
    // The settings page links to the logs, so one menu entry covers both.
    $manage = has_capability('aiplacement/sectionchat:manage', $context);
    if ($manage || has_capability('aiplacement/sectionchat:viewlogs', $context)) {
        $navigation->add(
            get_string($manage ? 'coursesettings' : 'logs', 'aiplacement_sectionchat'),
            new moodle_url('/ai/placement/sectionchat/' . ($manage ? 'coursesettings.php' : 'logs.php'), ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'aiplacement_sectionchat',
            new pix_icon('i/settings', ''),
        );
    }
}
