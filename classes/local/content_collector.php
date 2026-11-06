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
 * Collects one section's content as this user can see it. Quiz questions are never included:
 * the tutor reaches those through tools.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_collector {
    /** @var int Largest PDF sent to Claude, in bytes. */
    const MAX_PDF_BYTES = 10 * 1024 * 1024;

    /** @var int Largest uploaded text or DOCX file read, in bytes. */
    const MAX_FILE_BYTES = 20 * 1024 * 1024;

    /** @var int Most characters one activity returns to a tool call. */
    const MAX_ACTIVITY_CHARS = 60000;

    /**
     * Constructor.
     *
     * @param section_session $session The section and user.
     */
    public function __construct(
        /** @var section_session The section and user. */
        private section_session $session,
    ) {
    }

    /**
     * The section's text bundle.
     *
     * @return string
     */
    public function bundle(): string {
        $maxchars = (int) get_config('aiplacement_sectionchat', 'maxchars') ?: 150000;
        $cmids = array_keys($this->session->visible_cms());
        sort($cmids);
        // Two users share an entry only when they see exactly the same activities.
        $key = sha1(json_encode([$this->session->section->id, $this->session->course->cacherev, $cmids, $maxchars]));
        $cache = \cache::make('aiplacement_sectionchat', 'sectionbundle');
        $bundle = $cache->get($key);
        if ($bundle === false) {
            $bundle = $this->build($maxchars);
            $cache->set($key, $bundle);
        }
        return $bundle;
    }

    /**
     * Build the bundle.
     *
     * @param int $maxchars Total size cap.
     * @return string
     */
    private function build(int $maxchars): string {
        $session = $this->session;
        $parts = [
            '<course name="' . $this->attribute($session->course_name()) . '">' . "\n" .
                $this->plain($session->course->summary, (int) $session->course->summaryformat, $session->context) . "\n</course>",
            '<section name="' . $this->attribute($session->section_name()) . '">' . "\n" .
                $this->plain((string) $session->section->summary, (int) $session->section->summaryformat, $session->context) .
                "\n</section>",
        ];
        foreach ($session->visible_cms() as $cm) {
            $parts[] = sprintf(
                '<activity id="%d" type="%s" name="%s">%s%s%s</activity>',
                $cm->id,
                $cm->modname,
                $this->attribute($cm->get_formatted_name()),
                "\n",
                $this->neutralise($this->activity_text($cm, false)),
                "\n",
            );
        }
        $bundle = implode("\n\n", $parts);
        if (\core_text::strlen($bundle) > $maxchars) {
            $bundle = \core_text::substr($bundle, 0, $maxchars) . "\n\n[The section is longer than this. " .
                'What follows was cut. Use get_activity_content to read a specific activity in full.]';
        }
        return $bundle;
    }

    /**
     * An activity as content blocks for a tool result: text, or the PDF itself.
     *
     * @param \cm_info $cm The activity, already checked against the section and the user.
     * @return array Tool result content blocks.
     */
    public function activity_blocks(\cm_info $cm): array {
        if ($cm->modname === 'resource' && ($file = $this->main_file($cm)) && $file->get_mimetype() === 'application/pdf') {
            if ($file->get_filesize() <= self::MAX_PDF_BYTES) {
                return [[
                    'type' => 'document',
                    'title' => $cm->get_formatted_name(),
                    'source' => [
                        'type' => 'base64',
                        'media_type' => 'application/pdf',
                        'data' => base64_encode($file->get_content()),
                    ],
                ]];
            }
        }
        $text = $this->activity_text($cm, true);
        if (\core_text::strlen($text) > self::MAX_ACTIVITY_CHARS) {
            $text = \core_text::substr($text, 0, self::MAX_ACTIVITY_CHARS) . "\n[Cut here: the activity is longer than this.]";
        }
        return [['type' => 'text', 'text' => $this->neutralise($text) ?: '[This activity has no readable text.]']];
    }

    /**
     * An activity's text.
     *
     * @param \cm_info $cm The activity.
     * @param bool $full False leaves files for the tool to fetch.
     * @return string
     */
    private function activity_text(\cm_info $cm, bool $full): string {
        global $DB;
        $record = $DB->get_record($cm->modname, ['id' => $cm->instance]);
        if (!$record) {
            return '';
        }
        $intro = $this->intro($cm, $record);
        switch ($cm->modname) {
            case 'page':
                $body = $this->plain($record->content, (int) $record->contentformat, $cm->context);
                return trim($intro . "\n" . $body);
            case 'book':
                return trim($intro . "\n" . $this->book_text($cm));
            case 'resource':
                return trim($intro . "\n" . $this->file_text($cm));
            case 'url':
                return trim($intro . "\nLink: " . $record->externalurl);
            default:
                // Assignments, forums, quizzes and the rest: the instructions only.
                return $intro;
        }
    }

    /**
     * An activity's description, if it's shown to students right now.
     *
     * @param \cm_info $cm The activity.
     * @param \stdClass $record The activity's instance record.
     * @return string
     */
    private function intro(\cm_info $cm, \stdClass $record): string {
        if (!isset($record->intro)) {
            return '';
        }
        if ($cm->modname === 'assign' && empty($record->alwaysshowdescription) && $record->allowsubmissionsfromdate > time()) {
            return '';
        }
        return $this->plain($record->intro, (int) $record->introformat, $cm->context);
    }

    /**
     * A book's visible chapters.
     *
     * @param \cm_info $cm The book.
     * @return string
     */
    private function book_text(\cm_info $cm): string {
        global $DB;
        $chapters = $DB->get_records('book_chapters', ['bookid' => $cm->instance, 'hidden' => 0], 'pagenum ASC');
        $text = [];
        foreach ($chapters as $chapter) {
            $text[] = '## ' . format_string($chapter->title) . "\n" .
                $this->plain($chapter->content, (int) $chapter->contentformat, $cm->context);
        }
        return implode("\n\n", $text);
    }

    /**
     * The file a resource shows.
     *
     * @param \cm_info $cm The resource.
     * @return \stored_file|null
     */
    private function main_file(\cm_info $cm): ?\stored_file {
        $storage = get_file_storage();
        $files = $storage->get_area_files($cm->context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id ASC', false);
        return $files ? reset($files) : null;
    }

    /**
     * A resource's text, using the extractor for its file type.
     *
     * @param \cm_info $cm The resource.
     * @return string
     */
    private function file_text(\cm_info $cm): string {
        $file = $this->main_file($cm);
        if (!$file) {
            return '';
        }
        $mimetype = $file->get_mimetype();
        if ($file->get_filesize() > self::MAX_FILE_BYTES) {
            return '[File too large to read: ' . $file->get_filename() . ']';
        }
        if ($mimetype === 'application/pdf') {
            return '[PDF: ' . $file->get_filename() . '. Use get_activity_content to read it.]';
        }
        if ($mimetype === 'text/html') {
            return $this->plain($file->get_content(), FORMAT_HTML, $cm->context);
        }
        if (str_starts_with($mimetype, 'text/')) {
            return clean_param($file->get_content(), PARAM_NOTAGS);
        }
        if ($mimetype === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return $this->docx_text($file);
        }
        return '[File the tutor cannot read: ' . $file->get_filename() . ']';
    }

    /**
     * Text from a DOCX file.
     *
     * @param \stored_file $file The file.
     * @return string
     */
    private function docx_text(\stored_file $file): string {
        $path = $file->copy_content_to_temp();
        if (!$path) {
            return '';
        }
        $zip = new \ZipArchive();
        $xml = false;
        if ($zip->open($path) === true) {
            // The length stops a zip bomb.
            $xml = $zip->getFromName('word/document.xml', self::MAX_FILE_BYTES);
            $zip->close();
        }
        @unlink($path);
        if ($xml === false) {
            return '';
        }
        return html_entity_decode(trim(strip_tags(str_replace('</w:p>', "\n", $xml))), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Stored text as plain text.
     *
     * @param string|null $text The text.
     * @param int $format The Moodle text format.
     * @param \context $context Its context.
     * @return string
     */
    private function plain(?string $text, int $format, \context $context): string {
        if ((string) $text === '') {
            return '';
        }
        return trim(html_to_text(format_text($text, $format, ['context' => $context, 'filter' => false]), 0, false));
    }

    /**
     * Stop course content closing the tags that mark it as reference material.
     *
     * @param string $text The text.
     * @return string
     */
    private function neutralise(string $text): string {
        return preg_replace('~<(/?)\s*(section_material|activity|course|section)\b~i', '‹$1$2', $text);
    }

    /**
     * Make text safe for an attribute in the bundle.
     *
     * @param string $text The text.
     * @return string
     */
    private function attribute(string $text): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
