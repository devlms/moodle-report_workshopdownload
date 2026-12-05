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

namespace report_workshopdownload\local;

use core_text;
use stored_file;

/**
 * Every submission of a workshop as zip entries: a folder per submission and a spreadsheet.
 *
 * @package    report_workshopdownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class archive {
    /** @var int Longest folder name, in characters, before the number added for duplicates. */
    public const MAX_FOLDER = 100;

    /** @var \workshop */
    private $workshop;
    /** @var int Group to limit to, 0 for everyone. */
    private $groupid;
    /** @var array|null Zip entries, built once. */
    private $entries = null;
    /** @var \stdClass|null Counts, built with the entries. */
    private $summary = null;

    /**
     * Constructor.
     *
     * @param \workshop $workshop The workshop.
     * @param int $groupid Only submissions by members of this group, 0 for all.
     */
    public function __construct(\workshop $workshop, int $groupid = 0) {
        $this->workshop = $workshop;
        $this->groupid = $groupid;
    }

    /**
     * Whether the current user may see who wrote each submission.
     *
     * @return bool
     */
    public function shows_names(): bool {
        return has_capability('mod/workshop:viewauthornames', $this->workshop->context);
    }

    /**
     * How many submissions, files and bytes the zip holds.
     *
     * @return \stdClass submissions, files, bytes
     */
    public function summary(): \stdClass {
        $this->build();
        return $this->summary;
    }

    /**
     * The zip entries, in the form zip_packer takes: path => stored_file or [string content].
     *
     * @return array
     */
    public function files(): array {
        $this->build();
        return $this->entries;
    }

    /**
     * Write the zip into a directory.
     *
     * @param string $dir Directory, for example from make_request_directory().
     * @return string Path of the zip.
     */
    public function write(string $dir): string {
        $path = $dir . '/workshop-' . $this->workshop->cm->id . '-submissions.zip';
        if (!get_file_packer('application/zip')->archive_to_pathname($this->files(), $path)) {
            throw new \moodle_exception('cannotcreatezipfile', 'error');
        }
        return $path;
    }

    /**
     * Record the download in the logs.
     */
    public function log_download(): void {
        \report_workshopdownload\event\submissions_downloaded::create([
            'context' => $this->workshop->context,
            'other' => ['groupid' => $this->groupid, 'submissions' => $this->summary()->submissions],
        ])->trigger();
    }

    /**
     * Build the entries and the counts.
     */
    private function build(): void {
        global $DB;
        if ($this->entries !== null) {
            return;
        }
        $names = $this->shows_names();
        $submissions = $this->workshop->get_submissions('all', $this->groupid);
        if (!$names) {
            // Name order would hint at who wrote what.
            ksort($submissions);
        }
        $attachments = $this->area_files('submission_attachment');
        $embedded = $this->area_files('submission_content');
        $assessments = $this->assessment_counts();

        $this->entries = [];
        $this->summary = (object) ['submissions' => count($submissions), 'files' => 0, 'bytes' => 0];
        $rows = [];
        $used = [];
        $n = 0;
        foreach ($submissions as $submission) {
            $n++;
            $author = $names ? fullname(\user_picture::unalias($submission, null, 'authoridx', 'author')) : '';
            $folder = $this->folder($names ? $this->sort_name($submission) . ' - ' . $submission->title
                : get_string('submissionnumber', 'report_workshopdownload', $n), $used);
            $own = $attachments[$submission->id] ?? [];
            foreach ($own as $file) {
                $this->add($folder . '/attachments' . $file->get_filepath() . $file->get_filename(), $file);
            }
            foreach ($embedded[$submission->id] ?? [] as $file) {
                $this->add($folder . '/files' . $file->get_filepath() . $file->get_filename(), $file);
            }
            $text = $DB->get_record('workshop_submissions', ['id' => $submission->id], 'content, contentformat');
            $this->entries[$folder . '/submission.html'] = [$this->page($submission, $text, $author, $own)];
            $grade = $submission->gradeover ?? $submission->grade;
            $rows[] = [
                $folder,
                $author,
                $submission->title,
                // Year first, so the column sorts in any spreadsheet.
                userdate($submission->timemodified, '%Y-%m-%d %H:%M', 99, false),
                $grade === null ? '' : format_float($this->workshop->grade * $grade / 100, $this->workshop->gradedecimals, false),
                (string) ($assessments[$submission->id] ?? 0),
            ];
        }
        $this->entries['submissions.csv'] = [$this->csv($rows, $names)];
    }

    /**
     * Add a stored file to the entries and count it.
     *
     * @param string $path Path in the zip.
     * @param stored_file $file The file.
     */
    private function add(string $path, stored_file $file): void {
        $this->entries[$path] = $file;
        $this->summary->files++;
        $this->summary->bytes += (int) $file->get_filesize();
    }

    /**
     * "Lastname Firstname", the order teachers sort folders by.
     *
     * @param \stdClass $submission Submission with author fields.
     * @return string
     */
    private function sort_name(\stdClass $submission): string {
        return trim($submission->authorlastname . ' ' . $submission->authorfirstname);
    }

    /**
     * A safe, unique folder name.
     *
     * @param string $name Wanted name.
     * @param array $used Names already taken, updated.
     * @return string
     */
    private function folder(string $name, array &$used): string {
        // Characters Windows refuses in names become spaces, then core cleans the rest.
        $name = preg_replace('#[/\\\\:*?"<>|]+#', ' ', strip_tags($name));
        $name = trim(preg_replace('/\s+/', ' ', clean_filename($name)), ' .');
        $name = core_text::substr($name, 0, self::MAX_FOLDER);
        if ($name === '') {
            $name = 'Submission';
        }
        $folder = $name;
        $i = 2;
        while (isset($used[core_text::strtolower($folder)])) {
            $folder = $name . ' (' . $i++ . ')';
        }
        $used[core_text::strtolower($folder)] = true;
        return $folder;
    }

    /**
     * Files of one area for every submission, by submission id.
     *
     * @param string $area File area.
     * @return stored_file[][]
     */
    private function area_files(string $area): array {
        $files = get_file_storage()->get_area_files(
            $this->workshop->context->id,
            'mod_workshop',
            $area,
            false,
            'itemid, filepath, filename',
            false
        );
        $byitem = [];
        foreach ($files as $file) {
            $byitem[$file->get_itemid()][] = $file;
        }
        return $byitem;
    }

    /**
     * Number of assessments received per submission. Allocation adds rows with no grade, so those are left out.
     *
     * @return int[]
     */
    private function assessment_counts(): array {
        global $DB;
        return $DB->get_records_sql_menu(
            "SELECT a.submissionid, COUNT(a.id)
               FROM {workshop_assessments} a
               JOIN {workshop_submissions} s ON s.id = a.submissionid
              WHERE s.workshopid = :workshopid AND s.example = 0 AND a.grade IS NOT NULL
           GROUP BY a.submissionid",
            ['workshopid' => $this->workshop->id]
        );
    }

    /**
     * A web page with the submission text, readable offline.
     *
     * @param \stdClass $submission The submission.
     * @param \stdClass $text content and contentformat.
     * @param string $author Author name, empty when hidden.
     * @param stored_file[] $attachments Attached files.
     * @return string
     */
    private function page(\stdClass $submission, \stdClass $text, string $author, array $attachments): string {
        $content = str_replace('@@PLUGINFILE@@/', 'files/', (string) $text->content);
        $content = format_text(
            $content,
            $text->contentformat ?? FORMAT_HTML,
            ['context' => $this->workshop->context, 'filter' => false, 'para' => false]
        );
        $title = s($submission->title);
        $meta = [];
        if ($author !== '') {
            $meta[] = s($author);
        }
        $meta[] = s(userdate($submission->timemodified, get_string('strftimedatetime', 'langconfig')));
        $links = '';
        foreach ($attachments as $file) {
            $path = ltrim($file->get_filepath() . $file->get_filename(), '/');
            $href = implode('/', array_map('rawurlencode', explode('/', $path)));
            $links .= '<li><a href="attachments/' . $href . '">' . s($path) . '</a></li>';
        }
        if ($links !== '') {
            $links = '<h2>' . get_string('attachments', 'report_workshopdownload') . '</h2><ul>' . $links . '</ul>';
        }
        return '<!DOCTYPE html><html lang="' . s(current_language()) . '"><head><meta charset="utf-8"><title>' . $title . '</title>'
            . '<style>body{font-family:sans-serif;max-width:46em;margin:2em auto;padding:0 1em;line-height:1.5}'
            . 'img{max-width:100%;height:auto}</style></head><body>'
            . '<h1>' . $title . '</h1><p>' . implode(' &middot; ', $meta) . '</p>'
            . '<div>' . $content . '</div>' . $links . '</body></html>';
    }

    /**
     * The spreadsheet listing every submission.
     *
     * @param array $rows Rows.
     * @param bool $names Whether the author column has names.
     * @return string UTF-8 CSV with a byte order mark, so spreadsheets read accents right.
     */
    private function csv(array $rows, bool $names): string {
        $out = fopen('php://temp', 'r+');
        $head = [
            get_string('folder', 'report_workshopdownload'),
            get_string('author', 'report_workshopdownload'),
            get_string('title', 'report_workshopdownload'),
            get_string('lastmodified', 'report_workshopdownload'),
            get_string('gradeoutof', 'report_workshopdownload', format_float($this->workshop->grade, 0, false)),
            get_string('assessments', 'report_workshopdownload'),
        ];
        if (!$names) {
            unset($head[1]);
        }
        fputcsv($out, array_values($head), ',', '"', '');
        foreach ($rows as $row) {
            // Folder, author and title come from users: a leading = + - @ would run as a formula.
            foreach ([0, 1, 2] as $i) {
                if (preg_match('/^[=+\-@\t\r]/', $row[$i])) {
                    $row[$i] = "'" . $row[$i];
                }
            }
            if (!$names) {
                unset($row[1]);
            }
            fputcsv($out, array_values($row), ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return "\xEF\xBB\xBF" . $csv;
    }
}
