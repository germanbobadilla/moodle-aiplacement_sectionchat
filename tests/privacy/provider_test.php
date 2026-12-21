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

namespace aiplacement_sectionchat\privacy;

use aiplacement_sectionchat\local\conversation;
use aiplacement_sectionchat\local\data_manager;
use aiplacement_sectionchat\local\section_session;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/tutor_fixture.php');

/**
 * Tests for the privacy provider.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\local\data_manager::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    use \aiplacement_sectionchat\tutor_fixture;

    /** @var \context_course The course context. */
    private \context_course $context;

    /**
     * Give the student a conversation, a question and a mastery record.
     */
    private function make_data(): void {
        $this->make_course();
        $this->context = \context_course::instance($this->course->id);
        $this->queue_tool('record_mastery', ['topic' => 'Nouns', 'level' => 150]);
        $this->queue_tool('get_practice_question');
        $this->queue_reply([['type' => 'text', 'text' => 'Try this.']]);
        (new conversation(section_session::open($this->course->id, $this->section->id)))->send('Private words', 'quiz');
    }

    public function test_contexts_and_users(): void {
        $this->make_data();
        $contexts = provider::get_contexts_for_userid($this->student->id);
        $this->assertSame([(int) $this->context->id], array_map('intval', $contexts->get_contextids()));
        $userlist = new userlist($this->context, 'aiplacement_sectionchat');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $this->student->id], array_map('intval', $userlist->get_userids()));
    }

    public function test_export(): void {
        $this->make_data();
        $list = new approved_contextlist($this->student, 'aiplacement_sectionchat', [$this->context->id]);
        provider::export_user_data($list);
        $data = writer::with_context($this->context)->get_data([get_string('pluginname', 'aiplacement_sectionchat')]);
        $this->assertStringContainsString('Private words', json_encode($data));
        // The level was clamped to the 0-100 range.
        $this->assertSame(100, (int) $data->mastery[0]['level']);
    }

    public function test_delete_for_user_leaves_others(): void {
        global $DB;
        $this->make_data();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $DB->insert_record(data_manager::MASTERY, (object) ['userid' => $other->id, 'courseid' => $this->course->id,
            'sectionid' => $this->section->id, 'topic' => 'Verbs', 'level' => 10, 'timemodified' => time()]);

        provider::delete_data_for_user(new approved_contextlist($this->student, 'aiplacement_sectionchat', [$this->context->id]));

        $this->assertSame(0, $DB->count_records(data_manager::MSG));
        $this->assertSame(0, $DB->count_records(data_manager::CONV));
        $this->assertSame(0, $DB->count_records(data_manager::PENDING));
        $this->assertSame(0, $DB->count_records('question_usages', ['component' => 'aiplacement_sectionchat']));
        $this->assertSame(1, $DB->count_records(data_manager::MASTERY));
    }

    public function test_delete_for_users(): void {
        global $DB;
        $this->make_data();
        provider::delete_data_for_users(new approved_userlist($this->context, 'aiplacement_sectionchat', [$this->student->id]));
        $this->assertSame(0, $DB->count_records(data_manager::CONV));
    }

    public function test_delete_for_context(): void {
        global $DB;
        $this->make_data();
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records(data_manager::MASTERY));
        $this->assertSame(0, $DB->count_records(data_manager::PENDING));
    }

    public function test_deleting_the_course_removes_everything(): void {
        global $DB;
        $this->make_data();
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(data_manager::CONV));
        $this->assertSame(0, $DB->count_records(data_manager::PENDING));
        $this->assertSame(0, $DB->count_records('aiplacement_sectionchat_course'));
    }
}
