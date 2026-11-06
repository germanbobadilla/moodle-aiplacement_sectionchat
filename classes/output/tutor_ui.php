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

namespace aiplacement_sectionchat\output;

use aiplacement_sectionchat\local\course_settings;
use aiplacement_sectionchat\local\section_session;
use core\hook\output\before_footer_html_generation;

/**
 * Adds the drawer to course pages.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_ui {
    /**
     * Add the drawer, if this page and user should have it.
     *
     * @param before_footer_html_generation $hook
     */
    public static function add_to_page(before_footer_html_generation $hook): void {
        global $PAGE, $OUTPUT, $USER;
        if (!self::page_qualifies()) {
            return;
        }
        $courseid = (int) $PAGE->course->id;
        if (!section_session::available_in_course($courseid, $PAGE->context)) {
            return;
        }
        $settings = course_settings::load($courseid);
        $sections = self::sections($settings);
        if (!$sections) {
            return;
        }
        $modes = [];
        foreach ($settings->modes as $mode) {
            $modes[] = [
                'mode' => $mode,
                'label' => get_string('mode_' . $mode, 'aiplacement_sectionchat'),
                'prompt' => get_string('modeprompt_' . $mode, 'aiplacement_sectionchat'),
            ];
        }
        $hook->add_html($OUTPUT->render_from_template('aiplacement_sectionchat/drawer', [
            'courseid' => $courseid,
            'userid' => $USER->id,
            'sections' => json_encode($sections),
            'modes' => $modes,
        ]));
    }

    /**
     * Whether this is a course page the tutor belongs on.
     *
     * @return bool
     */
    private static function page_qualifies(): bool {
        global $PAGE;
        if (during_initial_install() || !get_config('aiplacement_sectionchat', 'version')) {
            return false;
        }
        if ($PAGE->context->contextlevel != CONTEXT_COURSE || $PAGE->course->id == SITEID) {
            return false;
        }
        // Editing mode redraws sections, and teachers editing a course don't need a tutor.
        return str_starts_with($PAGE->pagetype, 'course-view-')
            && $PAGE->get_ai_visibility_hint()
            && !$PAGE->user_is_editing();
    }

    /**
     * The sections that get a button.
     *
     * @param course_settings $settings The course's settings.
     * @return array Each with id and name.
     */
    private static function sections(course_settings $settings): array {
        global $PAGE;
        $format = course_get_format($PAGE->course);
        $sections = [];
        foreach (get_fast_modinfo($PAGE->course)->get_section_info_all() as $section) {
            if ($section->uservisible && $settings->has_section((int) $section->id)) {
                $sections[] = ['id' => (int) $section->id, 'name' => html_to_text($format->get_section_name($section), 0, false)];
            }
        }
        return $sections;
    }
}
