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

use aiplacement_sectionchat\local\course_settings;
use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/tutor_fixture.php');

/**
 * Tests that the web services enforce every access rule.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\external\send_message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\external\get_history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\external\clear_history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\external\answer_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\local\section_session::class)]
final class access_test extends \advanced_testcase {
    use \aiplacement_sectionchat\tutor_fixture;

    /**
     * Send a message to section 1.
     *
     * @return array
     */
    private function send(): array {
        return send_message::execute($this->course->id, $this->section->id, 'Hi', '');
    }

    public function test_send_returns_a_valid_structure(): void {
        $this->make_course();
        $this->queue_tool('get_practice_question');
        $this->queue_reply([['type' => 'text', 'text' => 'Hello']]);
        $result = external_api::clean_returnvalue(send_message::execute_returns(), $this->send());
        $this->assertSame(['assistant', 'question'], array_column($result['items'], 'type'));
    }

    public function test_history_and_clear_return_valid_structures(): void {
        $this->make_course();
        $this->queue_reply([['type' => 'text', 'text' => 'Hello']]);
        $this->send();
        $history = external_api::clean_returnvalue(get_history::execute_returns(),
            get_history::execute($this->course->id, $this->section->id));
        $this->assertCount(2, $history['items']);
        external_api::clean_returnvalue(clear_history::execute_returns(),
            clear_history::execute($this->course->id, $this->section->id));
        $this->assertSame([], get_history::execute($this->course->id, $this->section->id)['items']);
    }

    public function test_user_not_in_the_course_is_rejected(): void {
        $this->make_course();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        $this->send();
    }

    public function test_tutor_off_in_the_course_is_rejected(): void {
        $this->make_course();
        course_settings::save($this->course->id, false, course_settings::MODES, [], []);
        $this->expectExceptionMessage(get_string('error_notenabled', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_unapproved_course_is_rejected(): void {
        $this->make_course();
        course_settings::set_approved($this->course->id, false);
        $this->expectExceptionMessage(get_string('error_notenabled', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_saving_settings_keeps_the_approval(): void {
        $this->make_course();
        course_settings::save($this->course->id, true, ['teach'], [], [], 'Be brief.');
        $this->assertTrue(course_settings::load($this->course->id)->approved);
        course_settings::set_approved($this->course->id, false);
        course_settings::save($this->course->id, true, ['teach'], [], []);
        $this->assertFalse(course_settings::load($this->course->id)->approved);
    }

    public function test_placement_off_on_the_site_is_rejected(): void {
        $this->make_course();
        \core\plugininfo\aiplacement::enable_plugin('sectionchat', 0);
        $this->expectExceptionMessage(get_string('error_notenabled', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_ai_tools_off_in_the_course_are_respected(): void {
        global $DB;
        $this->make_course();
        $DB->set_field('course', 'enableaitools', 0, ['id' => $this->course->id]);
        $this->expectExceptionMessage(get_string('error_notenabled', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_capability_is_required(): void {
        global $DB;
        $this->make_course();
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('aiplacement/sectionchat:use', CAP_PROHIBIT, $role, \context_course::instance($this->course->id));
        $this->expectException(\required_capability_exception::class);
        $this->send();
    }

    public function test_hidden_section_is_rejected(): void {
        $this->make_course();
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        (new \core_courseformat\local\sectionactions($this->course))->set_visibility($section, false);
        $this->expectExceptionMessage(get_string('error_nosection', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_section_of_another_course_is_rejected(): void {
        $this->make_course();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $section = get_fast_modinfo($course)->get_section_info(1);
        $this->expectExceptionMessage(get_string('error_nosection', 'aiplacement_sectionchat'));
        send_message::execute($this->course->id, $section->id, 'Hi', '');
    }

    public function test_section_not_selected_by_the_teacher_is_rejected(): void {
        $this->make_course();
        course_settings::save($this->course->id, true, course_settings::MODES, [$this->other->id], []);
        $this->expectExceptionMessage(get_string('error_nosection', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_ai_policy_is_required_on_the_server(): void {
        $this->make_course();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($other);
        $this->expectExceptionMessage(get_string('error_policy', 'aiplacement_sectionchat'));
        $this->send();
    }

    public function test_cross_user_history_is_separate(): void {
        $this->make_course();
        $this->queue_reply([['type' => 'text', 'text' => 'Hello']]);
        $this->send();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($other);
        $this->assertSame([], get_history::execute($this->course->id, $this->section->id)['items']);
    }
}
