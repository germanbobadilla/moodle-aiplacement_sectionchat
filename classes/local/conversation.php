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

use aiplacement_sectionchat\local\tools\tool_base;

/**
 * One student's chat with one section's tutor.
 *
 * Only text goes back to Claude on later turns, plus notes for practice questions. Tool calls and
 * thinking blocks live only within the turn that made them, so history can be trimmed safely.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversation {
    /** @var int Claude calls per message. The last can't use tools, so the student always gets a reply. */
    const MAX_STEPS = 6;

    /** @var int Longest message a student can send. */
    const MAX_MESSAGE_CHARS = 4000;

    /** @var string Tags the tutor's Markdown may render to. No links or images: a poisoned course
     * page must not be able to phish students or send data out through an image URL. */
    const ALLOWED_TAGS = '<p><br><strong><b><em><i><ul><ol><li><code><pre><blockquote><h3><h4><h5><h6><hr>' .
        '<table><thead><tbody><tr><th><td>';

    /** @var \stdClass|null The conversation record, once there is one. */
    private ?\stdClass $conv;

    /** @var practice Practice questions for this section. */
    private practice $practice;

    /** @var array What to add to the chat for this request. */
    private array $items = [];

    /**
     * Constructor.
     *
     * @param section_session $session The section and user.
     */
    public function __construct(
        /** @var section_session The section and user. */
        private section_session $session,
    ) {
        global $DB;
        $this->practice = new practice($session);
        $this->conv = $DB->get_record(data_manager::CONV, [
            'userid' => $session->userid,
            'sectionid' => $session->section->id,
        ]) ?: null;
    }

    /**
     * Send a student's message.
     *
     * @param string $text The message.
     * @param string $mode A mode from a drawer button, or empty.
     * @return array Items to add to the chat.
     */
    public function send(string $text, string $mode): array {
        $text = trim(clean_param($text, PARAM_TEXT));
        if ($text === '' || \core_text::strlen($text) > self::MAX_MESSAGE_CHARS) {
            throw new \moodle_exception('error_messagelength', 'aiplacement_sectionchat', '', self::MAX_MESSAGE_CHARS);
        }
        if ($mode !== '' && !$this->session->settings->allows($mode)) {
            throw new \moodle_exception('error_modedisabled', 'aiplacement_sectionchat');
        }
        return $this->guarded(function () use ($text, $mode) {
            $this->check_limits();
            $this->add('user', $text);
            \aiplacement_sectionchat\event\message_sent::create([
                'context' => $this->session->context,
                'objectid' => $this->conv->id,
                'other' => ['sectionid' => $this->session->section->id, 'mode' => $mode],
            ])->trigger();
            $this->run($mode);
        });
    }

    /**
     * Grade an answer from a question card, then let the tutor respond. The grade stands even if
     * Claude is unavailable.
     *
     * @param int $pendingid The question.
     * @param string $response The student's answer.
     * @return array Items to add to the chat.
     */
    public function answer(int $pendingid, string $response): array {
        return $this->guarded(function () use ($pendingid, $response) {
            $this->practice->answer($pendingid, $response);
            $this->add('user', $this->practice->graded['response']);
            $this->collect_practice();
            $this->check_limits();
            $this->run('');
        });
    }

    /**
     * The chat so far, for the drawer.
     *
     * @return array Items.
     */
    public function history(): array {
        global $DB;
        if (!$this->conv) {
            return [];
        }
        $items = [];
        $records = $DB->get_records(data_manager::MSG, ['convid' => $this->conv->id], 'id ASC');
        $open = $this->practice->open_question();
        foreach ($records as $record) {
            if ($record->role === 'user') {
                $items[] = ['type' => 'user', 'html' => s($record->content)];
            } else if ($record->role === 'assistant') {
                $items[] = ['type' => 'assistant', 'html' => $this->render($record->content)];
            } else {
                $data = json_decode($record->content, true);
                if ($data['kind'] === 'question') {
                    $data['card']['answered'] = !$open || (int) $open->id !== (int) $data['card']['pendingid'];
                    $items[] = $this->question_item($data['card']);
                } else if ($data['kind'] === 'result') {
                    $items[] = $this->result_item($data['result']);
                }
            }
        }
        return $items;
    }

    /**
     * Start again: delete the chat and any unanswered question. Answered questions and mastery stay.
     */
    public function clear(): void {
        global $DB;
        if ($this->conv) {
            $DB->delete_records(data_manager::MSG, ['convid' => $this->conv->id]);
            $DB->delete_records(data_manager::CONV, ['id' => $this->conv->id]);
            $this->conv = null;
        }
        if ($open = $this->practice->open_question()) {
            data_manager::delete_practice([$open]);
        }
    }

    /**
     * Run a step of the chat, showing the tutor's own errors in the chat rather than as a failure.
     *
     * @param callable $step The step.
     * @return array Items to add to the chat.
     */
    private function guarded(callable $step): array {
        try {
            $step();
        } catch (\moodle_exception $e) {
            if ($e->module !== 'aiplacement_sectionchat') {
                throw $e;
            }
            $this->items[] = ['type' => 'error', 'html' => s($e->getMessage())];
        }
        return $this->items;
    }

    /**
     * Stop when the user or site has sent too many messages this hour.
     *
     * @throws \moodle_exception When a limit is reached.
     */
    private function check_limits(): void {
        global $DB;
        $since = time() - HOURSECS;
        $userlimit = (int) get_config('aiplacement_sectionchat', 'userlimit');
        if ($userlimit > 0) {
            $count = $DB->count_records_sql(
                'SELECT COUNT(1)
                   FROM {' . data_manager::MSG . '} m
                   JOIN {' . data_manager::CONV . "} c ON c.id = m.convid
                  WHERE c.userid = ? AND m.role = 'user' AND m.timecreated >= ?",
                [$this->session->userid, $since],
            );
            if ($count >= $userlimit) {
                throw new \moodle_exception('error_userlimit', 'aiplacement_sectionchat');
            }
        }
        $sitelimit = (int) get_config('aiplacement_sectionchat', 'sitelimit');
        if ($sitelimit > 0) {
            $count = $DB->count_records_select(data_manager::MSG, "role = 'user' AND timecreated >= ?", [$since]);
            if ($count >= $sitelimit) {
                throw new \moodle_exception('error_sitelimit', 'aiplacement_sectionchat');
            }
        }
    }

    /**
     * Call Claude and run its tools until it answers.
     *
     * @param string $mode This turn's mode, or empty.
     */
    private function run(string $mode): void {
        // Waiting on Claude mustn't block the student's other pages.
        \core\session\manager::write_close();
        \core_php_time_limit::raise(claude_client::TIMEOUT * self::MAX_STEPS);

        $tools = tool_base::for_session($this->session, $this->practice);
        $definitions = array_map(fn($tool) => $tool->definition(), array_values($tools));
        $system = (new prompt_builder($this->session))->system($mode, $this->practice->open_question());
        $messages = $this->messages();
        $text = [];
        $tokensin = 0;
        $tokensout = 0;

        for ($step = 1; $step <= self::MAX_STEPS; $step++) {
            $response = claude_client::create($system, $definitions, $messages, $step === self::MAX_STEPS);
            $tokensin += ($response->usage->input_tokens ?? 0) + ($response->usage->cache_read_input_tokens ?? 0)
                + ($response->usage->cache_creation_input_tokens ?? 0);
            $tokensout += $response->usage->output_tokens ?? 0;
            foreach ($response->content as $block) {
                if ($block->type === 'text' && trim($block->text) !== '') {
                    $text[] = $block->text;
                }
            }
            if ($response->stop_reason !== 'tool_use') {
                break;
            }
            $messages[] = (object) ['role' => 'assistant', 'content' => $response->content];
            $results = [];
            foreach ($response->content as $block) {
                if ($block->type === 'tool_use') {
                    $results[] = $this->run_tool($tools, $block);
                }
            }
            $messages[] = (object) ['role' => 'user', 'content' => $results];
        }

        $reply = implode("\n\n", $text);
        if ($response->stop_reason === 'refusal' || ($reply === '' && !$this->practice->asked)) {
            $reply = get_string('error_noreply', 'aiplacement_sectionchat');
        } else if ($response->stop_reason === 'max_tokens') {
            $reply .= "\n\n" . get_string('error_cutoff', 'aiplacement_sectionchat');
        }
        if ($reply !== '') {
            $this->add('assistant', $reply, $tokensin, $tokensout);
            $this->items[] = ['type' => 'assistant', 'html' => $this->render($reply)];
        }
        $this->collect_practice();
    }

    /**
     * Run one tool and record that it ran.
     *
     * @param tool_base[] $tools The available tools.
     * @param \stdClass $block The tool_use block.
     * @return array The tool_result block.
     */
    private function run_tool(array $tools, \stdClass $block): array {
        $input = (array) $block->input;
        $result = ['type' => 'tool_result', 'tool_use_id' => $block->id];
        try {
            if (!isset($tools[$block->name])) {
                throw new \moodle_exception('error_notinsection', 'aiplacement_sectionchat');
            }
            $output = $tools[$block->name]->execute($input);
            $result['content'] = is_array($output) && isset($output['blocks']) ? $output['blocks']
                : json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\moodle_exception $e) {
            if ($e->module !== 'aiplacement_sectionchat') {
                throw $e;
            }
            $result['content'] = $e->getMessage();
            $result['is_error'] = true;
        }
        $this->add('tool', json_encode(['kind' => 'call', 'tool' => $block->name, 'input' => $input,
            'ok' => empty($result['is_error'])]));
        // A graded answer belongs in the chat before the tutor's words about it.
        if ($this->practice->graded) {
            $this->collect_practice();
        }
        return $result;
    }

    /**
     * Show and store what practice did during this request.
     */
    private function collect_practice(): void {
        if ($this->practice->graded) {
            $result = $this->practice->graded;
            $this->practice->graded = null;
            $this->add('tool', json_encode(['kind' => 'result', 'result' => $result]));
            $this->items[] = $this->result_item($result);
        }
        if ($this->practice->asked) {
            $card = $this->practice->asked;
            $this->practice->asked = null;
            $this->add('tool', json_encode(['kind' => 'question', 'card' => $card]));
            $this->items[] = $this->question_item($card);
        }
    }

    /**
     * The stored chat as API messages. Practice events become notes.
     *
     * @return array
     */
    private function messages(): array {
        global $DB;
        $limit = max(1, (int) get_config('aiplacement_sectionchat', 'maxturns')) * 4;
        $records = array_reverse($DB->get_records(data_manager::MSG, ['convid' => $this->conv->id], 'id DESC', '*', 0, $limit));
        $messages = [];
        foreach ($records as $record) {
            [$role, $text] = $this->to_api($record);
            if ($text === '' || (!$messages && $role !== 'user')) {
                continue;
            }
            $last = array_key_last($messages);
            if ($last !== null && $messages[$last]->role === $role) {
                $messages[$last]->content .= "\n\n" . $text;
            } else {
                $messages[] = (object) ['role' => $role, 'content' => $text];
            }
        }
        return $messages;
    }

    /**
     * One stored row as an API role and text.
     *
     * @param \stdClass $record The message record.
     * @return array Role and text; empty text means skip it.
     */
    private function to_api(\stdClass $record): array {
        if ($record->role !== 'tool') {
            return [$record->role, $record->content];
        }
        $data = json_decode($record->content, true);
        if ($data['kind'] === 'question') {
            $card = $data['card'];
            $options = array_map(fn($option) => $option['label'] . ': ' . $option['text'], $card['options']);
            return ['assistant', "[Practice question shown on a card]\n" . $card['text'] . "\n" . implode("\n", $options)];
        }
        if ($data['kind'] === 'result') {
            $result = $data['result'];
            return ['user', "[Server result for the practice question: {$result['outcome']}. " .
                "Teacher's feedback: " . ($result['feedback'] ?: 'none') . ']'];
        }
        return ['user', ''];
    }

    /**
     * Store a message, creating the conversation on first use.
     *
     * @param string $role user, assistant or tool.
     * @param string $content The content.
     * @param int $tokensin Input tokens.
     * @param int $tokensout Output tokens.
     */
    private function add(string $role, string $content, int $tokensin = 0, int $tokensout = 0): void {
        global $DB;
        $now = time();
        if (!$this->conv) {
            $this->conv = (object) [
                'userid' => $this->session->userid,
                'courseid' => $this->session->course->id,
                'sectionid' => $this->session->section->id,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $this->conv->id = $DB->insert_record(data_manager::CONV, $this->conv);
        } else {
            $DB->set_field(data_manager::CONV, 'timemodified', $now, ['id' => $this->conv->id]);
        }
        $DB->insert_record(data_manager::MSG, (object) [
            'convid' => $this->conv->id,
            'role' => $role,
            'content' => $content,
            'tokensin' => $tokensin,
            'tokensout' => $tokensout,
            'timecreated' => $now,
        ]);
    }

    /**
     * A question card as a chat item.
     *
     * @param array $card The card.
     * @return array
     */
    private function question_item(array $card): array {
        return ['type' => 'question', 'html' => s($card['text']), 'question' => $card];
    }

    /**
     * A graded answer as a chat item.
     *
     * @param array $result The result.
     * @return array
     */
    private function result_item(array $result): array {
        return ['type' => 'result', 'html' => s($result['feedback']), 'outcome' => $result['outcome']];
    }

    /**
     * Claude's Markdown as safe HTML.
     *
     * @param string $text Markdown.
     * @return string
     */
    private function render(string $text): string {
        $html = format_text($text, FORMAT_MARKDOWN, ['context' => $this->session->context, 'filter' => false]);
        return strip_tags($html, self::ALLOWED_TAGS);
    }
}
