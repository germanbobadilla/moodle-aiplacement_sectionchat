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
 * A course's tutor settings.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_settings {
    /** @var string[] Every mode, in the order the drawer shows them. */
    const MODES = ['teach', 'quiz', 'summarize', 'explain', 'review'];

    /** @var string[] What an administrator checks before approving a course. */
    const CRITERIA = ['microlearning', 'syllabus', 'ppp', 'practice'];

    /** @var string The settings table. */
    const TABLE = 'aiplacement_sectionchat_course';

    /**
     * Constructor.
     *
     * @param int $courseid The course.
     * @param bool $enabled Whether the tutor is on.
     * @param string[] $modes Allowed modes.
     * @param int[] $sections Section ids with a tutor; empty means all.
     * @param int[] $quizzes Quiz cmids the teacher released for practice.
     * @param bool $approved Whether an administrator approved the course for the tutor.
     * @param string $teachingstyle The course's own teaching style; empty uses the site's.
     */
    public function __construct(
        /** @var int The course. */
        public readonly int $courseid,
        /** @var bool Whether the tutor is on. */
        public readonly bool $enabled,
        /** @var string[] Allowed modes. */
        public readonly array $modes,
        /** @var int[] Section ids with a tutor; empty means all. */
        public readonly array $sections,
        /** @var int[] Quiz cmids the teacher released for practice. */
        public readonly array $quizzes,
        /** @var bool Whether an administrator approved the course for the tutor. */
        public readonly bool $approved = false,
        /** @var string The course's own teaching style; empty uses the site's. */
        public readonly string $teachingstyle = '',
    ) {
    }

    /**
     * Load a course's settings. A course nobody has configured is off.
     *
     * @param int $courseid The course.
     * @return self
     */
    public static function load(int $courseid): self {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['courseid' => $courseid]);
        if (!$record) {
            return new self($courseid, false, self::MODES, [], []);
        }
        $modes = array_values(array_intersect(self::MODES, json_decode((string) $record->modes, true) ?: []));
        return new self(
            $courseid,
            (bool) $record->enabled,
            $modes,
            array_map('intval', json_decode((string) $record->sections, true) ?: []),
            array_map('intval', json_decode((string) $record->quizzes, true) ?: []),
            !empty($record->approved),
            trim((string) ($record->teachingstyle ?? '')),
        );
    }

    /**
     * Save a course's settings.
     *
     * @param int $courseid The course.
     * @param bool $enabled Whether the tutor is on.
     * @param string[] $modes Allowed modes.
     * @param int[] $sections Section ids; empty means all.
     * @param int[] $quizzes Quiz cmids released for practice.
     * @param string|null $teachingstyle The course's own teaching style; null leaves it unchanged.
     */
    public static function save(int $courseid, bool $enabled, array $modes, array $sections, array $quizzes,
            ?string $teachingstyle = null): void {
        global $DB;
        $record = (object) [
            'courseid' => $courseid,
            'enabled' => (int) $enabled,
            'modes' => json_encode(array_values(array_intersect(self::MODES, $modes))),
            'sections' => json_encode(array_values(array_map('intval', $sections))),
            'quizzes' => json_encode(array_values(array_map('intval', $quizzes))),
            'timemodified' => time(),
        ];
        if ($teachingstyle !== null) {
            $record->teachingstyle = trim($teachingstyle);
        }
        if ($id = $DB->get_field(self::TABLE, 'id', ['courseid' => $courseid])) {
            $record->id = $id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
    }

    /**
     * Approve a course for the tutor, or withdraw approval. Only administrators may call this;
     * teachers' own settings never change it.
     *
     * @param int $courseid The course.
     * @param bool $approved Whether the course is approved.
     */
    public static function set_approved(int $courseid, bool $approved): void {
        global $DB;
        $fields = ['approved' => (int) $approved, 'timeapproved' => $approved ? time() : 0, 'timemodified' => time()];
        if ($id = $DB->get_field(self::TABLE, 'id', ['courseid' => $courseid])) {
            $DB->update_record(self::TABLE, (object) (['id' => $id] + $fields));
        } else {
            $DB->insert_record(self::TABLE, (object) ([
                'courseid' => $courseid,
                'enabled' => 0,
                'modes' => json_encode(self::MODES),
                'sections' => '[]',
                'quizzes' => '[]',
            ] + $fields));
        }
    }

    /**
     * Delete a course's settings.
     *
     * @param int $courseid The course.
     */
    public static function delete(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Whether a section has a tutor.
     *
     * @param int $sectionid The section id.
     * @return bool
     */
    public function has_section(int $sectionid): bool {
        return !$this->sections || in_array($sectionid, $this->sections, true);
    }

    /**
     * Whether a mode is allowed.
     *
     * @param string $mode The mode.
     * @return bool
     */
    public function allows(string $mode): bool {
        return in_array($mode, $this->modes, true);
    }
}
