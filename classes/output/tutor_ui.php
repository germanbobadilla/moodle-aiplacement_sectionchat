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
    /** @var int Default panel width in pixels. */
    const DEFAULT_WIDTH = 380;

    /** @var string Default first accent colour. */
    const DEFAULT_ACCENT1 = '#4f46e5';

    /** @var string Default second accent colour. */
    const DEFAULT_ACCENT2 = '#7c3aed';

    /** @var string[] Font choices and their CSS font stacks. Empty means the theme's font. */
    const FONTS = [
        'theme' => '',
        'system' => 'system-ui, -apple-system, Segoe UI, Roboto, sans-serif',
        'serif' => 'Georgia, Times New Roman, serif',
        'mono' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
    ];

    /** @var string[] Text size choices. */
    const FONT_SIZES = ['small' => '0.875rem', 'normal' => '0.9375rem', 'large' => '1.0625rem', 'xlarge' => '1.1875rem'];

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
        if (!section_session::available_in_course($courseid, \context_course::instance($courseid))) {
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
            'style' => self::style(),
            'solid' => get_config('aiplacement_sectionchat', 'panelstyle') === 'solid',
        ]));
    }

    /**
     * The admin's appearance settings as CSS variables. Every value is checked, so a setting
     * can't inject other CSS.
     *
     * @return string
     */
    public static function style(): string {
        $config = get_config('aiplacement_sectionchat');
        $colour = fn($value, $default) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) ? $value : $default;
        $width = (int) ($config->panelwidth ?? self::DEFAULT_WIDTH);
        $width = $width ? min(720, max(300, $width)) : self::DEFAULT_WIDTH;
        $vars = [
            '--sectionchat-accent-1' => $colour($config->accent1 ?? '', self::DEFAULT_ACCENT1),
            '--sectionchat-accent-2' => $colour($config->accent2 ?? '', self::DEFAULT_ACCENT2),
            '--sectionchat-width' => $width . 'px',
            '--sectionchat-font-size' => self::FONT_SIZES[$config->fontsize ?? ''] ?? self::FONT_SIZES['normal'],
        ];
        if ($font = self::FONTS[$config->font ?? ''] ?? '') {
            $vars['--sectionchat-font'] = $font;
        }
        $style = '';
        foreach ($vars as $name => $value) {
            $style .= "$name: $value; ";
        }
        return trim($style);
    }

    /**
     * Whether this is a page the tutor belongs on: the course page, or an activity in the course.
     * Quiz pages are left out, because the tutor must not help during a quiz.
     *
     * @return bool
     */
    private static function page_qualifies(): bool {
        global $PAGE;
        if (during_initial_install() || !get_config('aiplacement_sectionchat', 'version')) {
            return false;
        }
        if ($PAGE->course->id == SITEID || !$PAGE->get_ai_visibility_hint() || $PAGE->user_is_editing()) {
            // Editing mode redraws sections, and teachers editing a course don't need a tutor.
            return false;
        }
        if ($PAGE->context->contextlevel == CONTEXT_COURSE) {
            return str_starts_with($PAGE->pagetype, 'course-view-');
        }
        return $PAGE->context->contextlevel == CONTEXT_MODULE && $PAGE->cm
            && str_starts_with($PAGE->pagetype, 'mod-') && $PAGE->cm->modname !== 'quiz';
    }

    /**
     * The sections that get a button. On an activity page, only the activity's section.
     *
     * @param course_settings $settings The course's settings.
     * @return array Each with id and name.
     */
    private static function sections(course_settings $settings): array {
        global $PAGE;
        $format = course_get_format($PAGE->course);
        $sections = [];
        foreach (get_fast_modinfo($PAGE->course)->get_section_info_all() as $section) {
            if ($PAGE->cm && (int) $PAGE->cm->section !== (int) $section->id) {
                continue;
            }
            if ($section->uservisible && $settings->has_section((int) $section->id)) {
                $sections[] = ['id' => (int) $section->id, 'name' => html_to_text($format->get_section_name($section), 0, false)];
            }
        }
        return $sections;
    }
}
