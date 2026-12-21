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

namespace aiplacement_sectionchat\local;

use aiplacement_sectionchat\placement;

/**
 * One user's access to one section's tutor. Every entry point goes through open(), so the rules
 * live here and nowhere else.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_session {
    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @param \course_modinfo $modinfo Course contents as this user sees them.
     * @param \section_info $section The section.
     * @param course_settings $settings The course's tutor settings.
     * @param int $userid The user.
     */
    private function __construct(
        /** @var \stdClass The course. */
        public readonly \stdClass $course,
        /** @var \context_course The course context. */
        public readonly \context_course $context,
        /** @var \course_modinfo Course contents as this user sees them. */
        public readonly \course_modinfo $modinfo,
        /** @var \section_info The section. */
        public readonly \section_info $section,
        /** @var course_settings The course's tutor settings. */
        public readonly course_settings $settings,
        /** @var int The user. */
        public readonly int $userid,
    ) {
    }

    /**
     * The rules that don't depend on a section: is the tutor on in this course for this user?
     *
     * @param int $courseid The course.
     * @param \context_course $context The course context.
     * @return bool
     */
    public static function available_in_course(int $courseid, \context_course $context): bool {
        return placement::is_enabled_on_site()
            && \core_ai\manager::is_ai_tools_enabled_in_course($context)
            && ($settings = course_settings::load($courseid))->enabled
            && $settings->approved
            && has_capability('aiplacement/sectionchat:use', $context);
    }

    /**
     * Check everything and open a section for the current user.
     *
     * @param int $courseid The course.
     * @param int $sectionid The section id.
     * @param bool $forchat True when Claude will be called: also requires the AI policy and no quiz in progress.
     * @return self
     * @throws \moodle_exception If the user may not use this section's tutor.
     */
    public static function open(int $courseid, int $sectionid, bool $forchat = true): self {
        global $USER;
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        require_capability('aiplacement/sectionchat:use', $context);
        if (!self::available_in_course($courseid, $context)) {
            throw new \moodle_exception('error_notenabled', 'aiplacement_sectionchat');
        }
        $settings = course_settings::load($courseid);
        $modinfo = get_fast_modinfo($course, $USER->id);
        $section = $modinfo->get_section_info_by_id($sectionid, IGNORE_MISSING);
        if (!$section || !$section->uservisible || !$settings->has_section($sectionid)) {
            throw new \moodle_exception('error_nosection', 'aiplacement_sectionchat');
        }
        if ($forchat) {
            if (!\core_ai\manager::get_user_policy_status($USER->id)) {
                throw new \moodle_exception('error_policy', 'aiplacement_sectionchat');
            }
            if (practice::quiz_in_progress($courseid, $USER->id)) {
                throw new \moodle_exception('error_quizinprogress', 'aiplacement_sectionchat');
            }
        }
        return new self($course, $context, $modinfo, $section, $settings, (int) $USER->id);
    }

    /**
     * The section's name as the course format shows it.
     *
     * @return string Plain text.
     */
    public function section_name(): string {
        return html_to_text(course_get_format($this->course)->get_section_name($this->section), 0, false);
    }

    /**
     * The course's name.
     *
     * @return string Plain text.
     */
    public function course_name(): string {
        return format_string($this->course->fullname, true, ['context' => $this->context]);
    }

    /**
     * Activities in this section the user can reach.
     *
     * @return \cm_info[] Keyed by cmid.
     */
    public function visible_cms(): array {
        $cms = [];
        foreach ($this->modinfo->sections[$this->section->sectionnum] ?? [] as $cmid) {
            $cm = $this->modinfo->get_cm($cmid);
            if ($cm->uservisible && !$cm->deletioninprogress) {
                $cms[$cmid] = $cm;
            }
        }
        return $cms;
    }

    /**
     * One activity of this section, if the user can reach it.
     *
     * @param int $cmid The course module id.
     * @return \cm_info
     * @throws \moodle_exception If it isn't in this section or isn't visible to the user.
     */
    public function get_cm(int $cmid): \cm_info {
        $cms = $this->visible_cms();
        if (!isset($cms[$cmid])) {
            throw new \moodle_exception('error_notinsection', 'aiplacement_sectionchat');
        }
        return $cms[$cmid];
    }
}
