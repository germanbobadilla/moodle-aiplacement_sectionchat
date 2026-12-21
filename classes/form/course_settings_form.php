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

namespace aiplacement_sectionchat\form;

use aiplacement_sectionchat\local\course_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * The tutor's settings for a course.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_settings_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $course = $this->_customdata['course'];
        $component = 'aiplacement_sectionchat';
        $modinfo = get_fast_modinfo($course);

        $mform->addElement('hidden', 'id', $course->id);
        $mform->setType('id', PARAM_INT);

        if (!empty($this->_customdata['canapprove'])) {
            // Administrators approve the course: all four criteria must be met.
            $mform->addElement('header', 'approvalheader', get_string('approval', $component));
            $mform->setExpanded('approvalheader');
            $mform->addElement('static', 'approvalintro', '', get_string('approval_desc', $component));
            foreach (course_settings::CRITERIA as $criterion) {
                $mform->addElement('advcheckbox', "criteria[$criterion]", '', get_string('criterion_' . $criterion, $component));
            }
            $mform->addElement('header', 'tutorheader', get_string('coursesettings', $component));
            $mform->setExpanded('tutorheader');
        }

        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('course_enabled', $component),
            get_string('course_enabled_desc', $component),
        );
        if (empty($this->_customdata['approved']) && empty($this->_customdata['canapprove'])) {
            // Teachers can't switch on the tutor until an administrator approves the course.
            $mform->hardFreeze('enabled');
        }

        $modes = [];
        foreach (course_settings::MODES as $mode) {
            $modes[] = $mform->createElement('advcheckbox', "modes[$mode]", '', get_string('mode_' . $mode, $component));
        }
        $mform->addGroup($modes, 'modesgroup', get_string('course_modes', $component), '<br>', false);
        $mform->addHelpButton('modesgroup', 'course_modes', $component);

        $mform->addElement('textarea', 'teachingstyle', get_string('course_teachingstyle', $component),
            ['rows' => 8, 'cols' => 80]);
        $mform->setType('teachingstyle', PARAM_TEXT);
        $mform->addHelpButton('teachingstyle', 'course_teachingstyle', $component);

        $format = course_get_format($course);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sections[$section->id] = html_to_text($format->get_section_name($section), 0, false);
        }
        $mform->addElement('autocomplete', 'sections', get_string('course_sections', $component), $sections, [
            'multiple' => true,
            'noselectionstring' => get_string('course_allsections', $component),
        ]);
        $mform->setType('sections', PARAM_INT);

        $mform->addElement('header', 'quizheader', get_string('course_quizzes', $component));
        $mform->setExpanded('quizheader');
        $mform->addElement('static', 'quizwarning', '', get_string('course_quizzes_desc', $component));
        $quizzes = $modinfo->get_instances_of('quiz');
        foreach ($quizzes as $cm) {
            $label = $cm->get_formatted_name() . ' — ' . $format->get_section_name($cm->sectionnum);
            $mform->addElement('advcheckbox', "quizzes[{$cm->id}]", '', $label);
        }
        if (!$quizzes) {
            $mform->addElement('static', 'noquizzes', '', get_string('course_noquizzes', $component));
        }

        $this->add_action_buttons();
    }
}
