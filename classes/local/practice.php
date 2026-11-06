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

/**
 * Practice questions, drawn from quizzes the teacher released and graded by the question engine.
 *
 * Each question gets its own question usage owned by this plugin, which keeps shuffle order and
 * variant on the server. That's separate from quiz attempts, so practice never touches a grade.
 *
 * Correct answers never leave this class. Nothing here reads a right-answer summary or correct
 * response, so neither Claude nor the browser can receive one, before or after grading.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class practice {
    /** @var string[] Question types the tutor can ask. */
    const SUPPORTED = ['multichoice', 'truefalse', 'shortanswer', 'numerical'];

    /** @var int Slot of the only question in each usage. */
    const SLOT = 1;

    /** @var int Mistakes returned for review. */
    const MAX_MISTAKES = 10;

    /** @var array|null The card for a question asked during this request. */
    public ?array $asked = null;

    /** @var array|null The result of a question graded during this request. */
    public ?array $graded = null;

    /**
     * Constructor.
     *
     * @param section_session $session The section and user.
     */
    public function __construct(
        /** @var section_session The section and user. */
        private section_session $session,
    ) {
        self::load_engine();
    }

    /**
     * Load the question engine.
     */
    public static function load_engine(): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/lib.php');
        require_once($CFG->libdir . '/questionlib.php');
    }

    /**
     * Whether the user is partway through a real quiz attempt in this course. The tutor stays
     * closed until they finish, or it would be an open-book helper during the quiz.
     *
     * @param int $courseid The course.
     * @param int $userid The user.
     * @return bool
     */
    public static function quiz_in_progress(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {quiz_attempts} a
               JOIN {quiz} q ON q.id = a.quiz
              WHERE q.course = :courseid AND a.userid = :userid AND a.preview = 0
                    AND a.state IN ('inprogress', 'overdue')",
            ['courseid' => $courseid, 'userid' => $userid],
        );
    }

    /**
     * Quizzes in this section the tutor may use right now.
     *
     * @return \cm_info[]
     */
    public function quizzes(): array {
        global $DB;
        $quizzes = [];
        foreach ($this->session->visible_cms() as $cm) {
            if ($cm->modname !== 'quiz' || !in_array((int) $cm->id, $this->session->settings->quizzes, true)) {
                continue;
            }
            $timeopen = (int) $DB->get_field('quiz', 'timeopen', ['id' => $cm->instance]);
            if (!$timeopen || $timeopen <= time()) {
                $quizzes[$cm->id] = $cm;
            }
        }
        return $quizzes;
    }

    /**
     * The question waiting for this user's answer in this section.
     *
     * @return \stdClass|null
     */
    public function open_question(): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            data_manager::PENDING,
            ['userid' => $this->session->userid, 'sectionid' => $this->session->section->id, 'answered' => 0],
            'id DESC',
            '*',
            0,
            1,
        );
        return $records ? reset($records) : null;
    }

    /**
     * Ask a question. An unanswered question is asked again rather than replaced, so nobody can
     * read through a quiz's questions without answering them.
     *
     * @param int|null $quizcmid Only this quiz.
     * @param string|null $topic Prefer questions mentioning this.
     * @return array The question card, or an empty array when no question is available.
     */
    public function ask(?int $quizcmid = null, ?string $topic = null): array {
        if ($open = $this->open_question()) {
            return $this->card($open);
        }
        foreach ($this->candidates($quizcmid, $topic) as $candidate) {
            $pending = $this->start($candidate);
            if ($pending) {
                $card = $this->card($pending);
                $this->asked = $card;
                return $card;
            }
        }
        return [];
    }

    /**
     * Questions that could be asked, best first.
     *
     * @param int|null $quizcmid Only this quiz.
     * @param string|null $topic Prefer questions mentioning this.
     * @return \stdClass[] Records with questionid and quizcmid.
     * @throws \moodle_exception If the quiz isn't available in this section.
     */
    private function candidates(?int $quizcmid, ?string $topic): array {
        global $DB;
        $quizzes = $this->quizzes();
        if ($quizcmid) {
            if (!isset($quizzes[$quizcmid])) {
                throw new \moodle_exception('error_notinsection', 'aiplacement_sectionchat');
            }
            $quizzes = [$quizcmid => $quizzes[$quizcmid]];
        }
        $done = $DB->get_fieldset_select(
            data_manager::PENDING,
            'questionid',
            'userid = ? AND sectionid = ? AND answered = 1 AND fraction >= 0.9999999',
            [$this->session->userid, $this->session->section->id],
        );

        $fresh = [];
        $repeats = [];
        $topical = [];
        foreach ($quizzes as $cm) {
            $slots = \mod_quiz\question\bank\qbank_helper::get_question_structure($cm->instance, $cm->context);
            foreach ($slots as $slot) {
                // Random slots have no fixed question; media can't be shown to Claude or on the card.
                if (!empty($slot->random) || !in_array($slot->qtype, self::SUPPORTED, true)) {
                    continue;
                }
                if (preg_match('~<(img|audio|video|iframe|object)\b|@@PLUGINFILE@@~i', (string) $slot->questiontext)) {
                    continue;
                }
                $candidate = (object) ['questionid' => (int) $slot->questionid, 'quizcmid' => (int) $cm->id];
                if (in_array($slot->questionid, $done)) {
                    $repeats[] = $candidate;
                } else if ($topic && stripos(strip_tags($slot->questiontext) . ' ' . $slot->name, $topic) !== false) {
                    $topical[] = $candidate;
                } else {
                    $fresh[] = $candidate;
                }
            }
        }
        shuffle($topical);
        shuffle($fresh);
        shuffle($repeats);
        return array_merge($topical, $fresh, $repeats);
    }

    /**
     * Start a question in a new usage.
     *
     * @param \stdClass $candidate The question.
     * @return \stdClass|null The pending record, or null if this question can't be practised.
     */
    private function start(\stdClass $candidate): ?\stdClass {
        global $DB;
        $question = \question_bank::load_question($candidate->questionid);
        if ($question->qtype->name() === 'numerical' && $question->has_separate_unit_field()) {
            return null;
        }
        $quba = \question_engine::make_questions_usage_by_activity('aiplacement_sectionchat', $this->session->context);
        $quba->set_preferred_behaviour('immediatefeedback');
        $quba->add_question($question, 1);
        $quba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);

        $pending = (object) [
            'userid' => $this->session->userid,
            'courseid' => $this->session->course->id,
            'sectionid' => $this->session->section->id,
            'questionid' => $candidate->questionid,
            'quizcmid' => $candidate->quizcmid,
            'questionusageid' => $quba->get_id(),
            'variant' => $quba->get_variant(self::SLOT),
            'timecreated' => time(),
            'answered' => 0,
        ];
        $pending->id = $DB->insert_record(data_manager::PENDING, $pending);
        return $pending;
    }

    /**
     * What the student and Claude see of a question. No answers, fractions or feedback.
     *
     * @param \stdClass $pending The pending record.
     * @return array The card.
     */
    public function card(\stdClass $pending): array {
        $qa = \question_engine::load_questions_usage_by_activity($pending->questionusageid)->get_question_attempt(self::SLOT);
        $question = $qa->get_question();
        $text = $this->plain($question->format_questiontext($qa));
        $options = [];
        foreach ($this->choices($qa) as $letter => $choice) {
            $options[] = ['value' => $letter, 'label' => $letter, 'text' => $choice['text']];
        }
        return [
            'pendingid' => (int) $pending->id,
            'kind' => !$options ? 'text' : ($question instanceof \qtype_multichoice_multi_question ? 'multiple' : 'single'),
            'text' => $text,
            'options' => $options,
            'answered' => false,
        ];
    }

    /**
     * A question's options, keyed by the letter shown, with the value the engine expects.
     *
     * @param \question_attempt $qa The question attempt.
     * @return array Letter => [text, index].
     */
    private function choices(\question_attempt $qa): array {
        $question = $qa->get_question();
        $choices = [];
        if ($question instanceof \qtype_truefalse_question) {
            $choices['A'] = ['text' => get_string('true', 'qtype_truefalse'), 'index' => 1];
            $choices['B'] = ['text' => get_string('false', 'qtype_truefalse'), 'index' => 0];
        } else if ($question instanceof \qtype_multichoice_base) {
            foreach ($question->get_order($qa) as $index => $answerid) {
                $answer = $question->answers[$answerid];
                $choices[chr(65 + $index)] = [
                    'text' => $this->plain($question->format_text(
                        $answer->answer,
                        $answer->answerformat,
                        $qa,
                        'question',
                        'answer',
                        $answerid,
                    )),
                    'index' => $index,
                ];
            }
        }
        return $choices;
    }

    /**
     * Grade the student's answer. Each question is graded once.
     *
     * @param int $pendingid The pending record's id.
     * @param string $response Option letters separated by commas, or typed text.
     * @return array The result: outcome, fraction, response, feedback.
     * @throws \moodle_exception If the question isn't this user's open question in this section.
     */
    public function answer(int $pendingid, string $response): array {
        global $DB;
        $pending = $DB->get_record(data_manager::PENDING, [
            'id' => $pendingid,
            'userid' => $this->session->userid,
            'sectionid' => $this->session->section->id,
        ]);
        if (!$pending) {
            throw new \moodle_exception('error_notinsection', 'aiplacement_sectionchat');
        }
        if ($pending->answered) {
            throw new \moodle_exception('error_alreadyanswered', 'aiplacement_sectionchat');
        }

        $quba = \question_engine::load_questions_usage_by_activity($pending->questionusageid);
        $qa = $quba->get_question_attempt(self::SLOT);
        $quba->process_action(self::SLOT, $this->response_data($qa, $response) + ['-submit' => 1]);
        if (!$qa->get_state()->is_finished()) {
            throw new \moodle_exception('error_invalidresponse', 'aiplacement_sectionchat');
        }
        \question_engine::save_questions_usage_by_activity($quba);

        $fraction = (float) $qa->get_fraction();
        $pending->answered = 1;
        $pending->fraction = $fraction;
        $pending->response = (string) $qa->get_response_summary();
        $pending->timeanswered = time();
        $DB->update_record(data_manager::PENDING, $pending);

        \aiplacement_sectionchat\event\practice_question_answered::create([
            'context' => $this->session->context,
            'objectid' => $pending->id,
            'other' => ['sectionid' => $pending->sectionid, 'quizcmid' => $pending->quizcmid, 'fraction' => $fraction],
        ])->trigger();

        $question = $qa->get_question();
        $this->graded = [
            'pendingid' => (int) $pending->id,
            'outcome' => self::outcome($fraction),
            'fraction' => $fraction,
            'response' => $pending->response,
            'feedback' => $this->plain($question->format_generalfeedback($qa)),
        ];
        return $this->graded;
    }

    /**
     * Turn the student's answer into the data the question expects.
     *
     * @param \question_attempt $qa The question attempt.
     * @param string $response Option letters, or typed text.
     * @return array
     */
    private function response_data(\question_attempt $qa, string $response): array {
        $response = trim($response);
        $choices = $this->choices($qa);
        if (!$choices) {
            return ['answer' => clean_param($response, PARAM_TEXT)];
        }
        $picked = [];
        foreach (preg_split('/\s*,\s*/', $response, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            foreach ($choices as $letter => $choice) {
                $istext = \core_text::strtolower($part) === \core_text::strtolower($choice['text']);
                if ($istext || strcasecmp($part, (string) $letter) === 0) {
                    $picked[] = $choice['index'];
                }
            }
        }
        if (!$picked) {
            throw new \moodle_exception('error_invalidresponse', 'aiplacement_sectionchat');
        }
        if ($qa->get_question() instanceof \qtype_multichoice_multi_question) {
            $data = [];
            foreach ($picked as $index) {
                $data['choice' . $index] = 1;
            }
            return $data;
        }
        return ['answer' => $picked[0]];
    }

    /**
     * This student's recent wrong answers in this section, without the right ones.
     *
     * @return array
     */
    public function mistakes(): array {
        global $DB;
        $records = $DB->get_records_select(
            data_manager::PENDING,
            'userid = ? AND sectionid = ? AND answered = 1 AND fraction < 0.9999999',
            [$this->session->userid, $this->session->section->id],
            'timeanswered DESC',
            '*',
            0,
            self::MAX_MISTAKES,
        );
        $mistakes = [];
        foreach ($records as $record) {
            $qa = \question_engine::load_questions_usage_by_activity($record->questionusageid)->get_question_attempt(self::SLOT);
            $mistakes[] = [
                'question' => $this->card($record)['text'],
                'student_answer' => (string) $record->response,
                'outcome' => self::outcome((float) $record->fraction),
                'feedback' => $this->plain($qa->get_question()->format_generalfeedback($qa)),
            ];
        }
        return $mistakes;
    }

    /**
     * Correct, partial or incorrect.
     *
     * @param float $fraction The fraction.
     * @return string
     */
    public static function outcome(float $fraction): string {
        return $fraction >= 0.9999999 ? 'correct' : ($fraction > 0 ? 'partial' : 'incorrect');
    }

    /**
     * Question HTML as plain text.
     *
     * @param string $html The HTML.
     * @return string
     */
    private function plain(string $html): string {
        return trim(html_to_text($html, 0, false));
    }
}
