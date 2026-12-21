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

namespace aiplacement_sectionchat;

use aiplacement_sectionchat\local\course_settings;
use aiplacement_sectionchat\local\data_manager;
use aiplacement_sectionchat\local\practice;
use aiplacement_sectionchat\local\section_session;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/tutor_fixture.php');

/**
 * Tests for practice questions.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiplacement_sectionchat\local\practice::class)]
final class practice_test extends \advanced_testcase {
    use tutor_fixture;

    /**
     * Practice for section 1.
     *
     * @return practice
     */
    private function practice(): practice {
        return new practice(section_session::open($this->course->id, $this->section->id, false));
    }

    /**
     * Find the letter of an option by its text.
     *
     * @param array $card The card.
     * @param string $text The option's text.
     * @return string
     */
    private function letter(array $card, string $text): string {
        foreach ($card['options'] as $option) {
            if ($option['text'] === $text) {
                return $option['value'];
            }
        }
        $this->fail("No option '$text'");
    }

    public function test_card_never_holds_the_answer(): void {
        $this->make_course();
        $card = $this->practice()->ask();
        $json = json_encode($card);

        $this->assertCount(4, $card['options']);
        $this->assertSame(['pendingid', 'kind', 'text', 'options', 'answered'], array_keys($card));
        $this->assertSame(['value', 'label', 'text'], array_keys($card['options'][0]));
        // Per-option feedback from the generator, which would give the answer away.
        $this->assertStringNotContainsString('feedback', $json);
        $this->assertStringNotContainsString('fraction', $json);
        $this->assertStringNotContainsString('That is a', $json);
    }

    public function test_multichoice_is_graded(): void {
        $this->make_course(['multichoice']);
        $practice = $this->practice();
        $card = $practice->ask();
        $this->assertSame('single', $card['kind']);
        $this->assertSame('correct', $practice->answer($card['pendingid'], $this->letter($card, 'One'))['outcome']);
    }

    public function test_truefalse_and_typed_answers(): void {
        $this->make_course(['truefalse', 'shortanswer', 'numerical']);
        $practice = $this->practice();
        $seen = [];
        for ($i = 0; $i < 3; $i++) {
            $card = $practice->ask();
            if ($card['kind'] === 'single') {
                $seen['truefalse'] = $practice->answer($card['pendingid'], $this->letter($card, 'True'))['outcome'];
            } else if (str_contains($card['text'], 'amphibian')) {
                $seen['shortanswer'] = $practice->answer($card['pendingid'], 'frog')['outcome'];
            } else {
                $seen['numerical'] = $practice->answer($card['pendingid'], '3.14')['outcome'];
            }
        }
        $this->assertSame(['correct', 'correct', 'correct'], array_values($seen));
        $this->assertCount(3, $seen);
    }

    public function test_wrong_answer_is_graded_and_shows_in_mistakes_without_the_answer(): void {
        $this->make_course();
        $practice = $this->practice();
        $card = $practice->ask();
        $result = $practice->answer($card['pendingid'], $this->letter($card, 'Two'));
        $this->assertSame('incorrect', $result['outcome']);

        $mistakes = $practice->mistakes();
        $this->assertCount(1, $mistakes);
        $this->assertStringContainsString('Two', $mistakes[0]['student_answer']);
        $this->assertSame(['question', 'student_answer', 'outcome', 'feedback'], array_keys($mistakes[0]));
    }

    public function test_practice_makes_no_quiz_attempts_or_grades(): void {
        global $DB;
        $this->make_course();
        $practice = $this->practice();
        $card = $practice->ask();
        $practice->answer($card['pendingid'], $this->letter($card, 'One'));

        $this->assertSame(0, $DB->count_records('quiz_attempts'));
        $this->assertSame(0, $DB->count_records('quiz_grades'));
        $this->assertSame(1, $DB->count_records('question_usages', ['component' => 'aiplacement_sectionchat']));
    }

    public function test_a_question_is_graded_once(): void {
        $this->make_course();
        $practice = $this->practice();
        $card = $practice->ask();
        $practice->answer($card['pendingid'], $this->letter($card, 'Two'));
        $this->expectExceptionMessage(get_string('error_alreadyanswered', 'aiplacement_sectionchat'));
        $practice->answer($card['pendingid'], $this->letter($card, 'One'));
    }

    public function test_unanswered_question_is_repeated_not_replaced(): void {
        $this->make_course(['multichoice', 'truefalse']);
        $practice = $this->practice();
        $first = $practice->ask();
        $practice->asked = null;
        $this->assertSame($first['pendingid'], $practice->ask()['pendingid']);
        $this->assertNull($practice->asked);
    }

    public function test_another_users_question_is_rejected(): void {
        $this->make_course();
        $card = $this->practice()->ask();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($other);
        $this->expectExceptionMessage(get_string('error_notinsection', 'aiplacement_sectionchat'));
        $this->practice()->answer($card['pendingid'], 'A');
    }

    public function test_another_sections_question_is_rejected(): void {
        $this->make_course();
        $card = $this->practice()->ask();
        $other = new practice(section_session::open($this->course->id, $this->other->id, false));
        $this->expectExceptionMessage(get_string('error_notinsection', 'aiplacement_sectionchat'));
        $other->answer($card['pendingid'], 'A');
    }

    public function test_quiz_in_another_section_is_rejected(): void {
        $this->make_course();
        $other = new practice(section_session::open($this->course->id, $this->other->id, false));
        $this->assertSame([], $other->ask());
        $this->expectExceptionMessage(get_string('error_notinsection', 'aiplacement_sectionchat'));
        $other->ask((int) $this->quiz->cmid);
    }

    public function test_quiz_must_be_released_by_the_teacher(): void {
        $this->make_course();
        course_settings::save($this->course->id, true, course_settings::MODES, [], []);
        $this->assertSame([], $this->practice()->ask());
    }

    public function test_hidden_quiz_is_not_used(): void {
        $this->make_course();
        set_coursemodule_visible($this->quiz->cmid, 0);
        rebuild_course_cache($this->course->id, true);
        $this->assertSame([], $this->practice()->ask());
    }

    public function test_quiz_that_has_not_opened_is_not_used(): void {
        global $DB;
        $this->make_course();
        $DB->set_field('quiz', 'timeopen', time() + DAYSECS, ['id' => $this->quiz->id]);
        $this->assertSame([], $this->practice()->ask());
    }

    public function test_questions_with_media_are_skipped(): void {
        global $DB;
        $this->make_course();
        $DB->set_field_select('question', 'questiontext', '<img src="@@PLUGINFILE@@/a.png">', 'id > 0');
        $this->assertSame([], $this->practice()->ask());
    }

    public function test_attempt_in_progress_locks_the_tutor(): void {
        global $DB;
        $this->make_course();
        $this->assertFalse(practice::quiz_in_progress($this->course->id, $this->student->id));
        $DB->insert_record('quiz_attempts', (object) ['quiz' => $this->quiz->id, 'userid' => $this->student->id, 'attempt' => 1,
            'uniqueid' => 99, 'layout' => '', 'state' => 'inprogress', 'preview' => 0]);
        $this->assertTrue(practice::quiz_in_progress($this->course->id, $this->student->id));
        $this->expectExceptionMessage(get_string('error_quizinprogress', 'aiplacement_sectionchat'));
        section_session::open($this->course->id, $this->section->id);
    }

    public function test_cleanup_deletes_stale_questions_with_their_usage(): void {
        global $DB;
        $this->make_course();
        $card = $this->practice()->ask();
        $DB->set_field(data_manager::PENDING, 'timecreated', time() - 30 * DAYSECS, ['id' => $card['pendingid']]);
        (new task\cleanup_messages())->execute();
        $this->assertSame(0, $DB->count_records(data_manager::PENDING));
        $this->assertSame(0, $DB->count_records('question_usages', ['component' => 'aiplacement_sectionchat']));
    }
}
