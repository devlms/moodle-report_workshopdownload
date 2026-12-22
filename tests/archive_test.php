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

namespace report_workshopdownload;

use report_workshopdownload\local\archive;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_workshopdownload\local\archive::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_workshopdownload\event\submissions_downloaded::class)]
/**
 * Tests for the submissions archive.
 *
 * @package    report_workshopdownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_workshopdownload\local\archive
 * @covers     \report_workshopdownload\event\submissions_downloaded
 */
final class archive_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $teacher;
    /** @var \cm_info */
    private $cm;
    /** @var \workshop */
    private $workshop;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $record = $this->getDataGenerator()->create_module('workshop', [
            'course' => $this->course->id,
            'grade' => 80,
            'gradedecimals' => 2,
        ]);
        [$course, $cm] = get_course_and_cm_from_instance($record->id, 'workshop');
        $this->cm = $cm;
        $this->workshop = new \workshop($record, $cm, $course);
        $this->setUser($this->teacher);
    }

    /**
     * Add a student and their submission.
     *
     * @param string $first First name.
     * @param string $last Last name.
     * @param string $title Submission title.
     * @param array $options Extra submission fields.
     * @return array [user, submission id]
     */
    private function submit(string $first, string $last, string $title, array $options = []): array {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => $first, 'lastname' => $last]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $id = $generator->create_submission($this->workshop->id, $user->id, ['title' => $title] + $options);
        return [$user, $id];
    }

    /**
     * Store a file in a submission's area.
     *
     * @param int $submissionid Submission id.
     * @param string $area submission_attachment or submission_content.
     * @param string $name File name.
     * @param string $content Content.
     * @param string $path File path.
     */
    private function attach(int $submissionid, string $area, string $name, string $content, string $path = '/'): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $this->workshop->context->id,
            'component' => 'mod_workshop',
            'filearea' => $area,
            'itemid' => $submissionid,
            'filepath' => $path,
            'filename' => $name,
        ], $content);
    }

    /**
     * The names of the entries, in order.
     *
     * @param archive $archive
     * @return string[]
     */
    private function paths(archive $archive): array {
        $paths = array_keys($archive->files());
        sort($paths);
        return $paths;
    }

    public function test_one_folder_per_submission_named_after_author_and_title(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water cycle');
        $this->attach($id, 'submission_attachment', 'essay.pdf', 'PDF');
        $this->attach($id, 'submission_content', 'chart.png', 'PNG');

        $this->assertSame([
            'Benali Amira - Water cycle/attachments/essay.pdf',
            'Benali Amira - Water cycle/files/chart.png',
            'Benali Amira - Water cycle/submission.html',
            'submissions.csv',
        ], $this->paths(new archive($this->workshop)));
    }

    public function test_attachments_keep_their_subfolders(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water cycle');
        $this->attach($id, 'submission_attachment', 'data.csv', 'a,b', '/raw/');

        $this->assertContains('Benali Amira - Water cycle/attachments/raw/data.csv', $this->paths(new archive($this->workshop)));
    }

    public function test_example_submissions_are_left_out(): void {
        $this->submit('Amira', 'Benali', 'Water cycle');
        $this->submit('Tom', 'Hart', 'Model answer', ['example' => 1]);

        $this->assertSame(1, (new archive($this->workshop))->summary()->submissions);
        $this->assertNotContains('Hart Tom - Model answer/submission.html', $this->paths(new archive($this->workshop)));
    }

    public function test_same_folder_name_gets_a_number(): void {
        $this->submit('Sam', 'Lee', 'Essay');
        $this->submit('Sam', 'Lee', 'Essay');

        $paths = $this->paths(new archive($this->workshop));
        $this->assertContains('Lee Sam - Essay/submission.html', $paths);
        $this->assertContains('Lee Sam - Essay (2)/submission.html', $paths);
    }

    public function test_unsafe_characters_are_removed_from_folder_names(): void {
        $this->submit('Amira', 'Benali', 'Part 1/2: "Rivers"?');

        $folders = array_filter($this->paths(new archive($this->workshop)), fn($p) => str_ends_with($p, 'submission.html'));
        $this->assertCount(1, $folders);
        $folder = dirname(reset($folders));
        $this->assertStringStartsWith('Benali Amira - ', $folder);
        $this->assertDoesNotMatchRegularExpression('#[/\\\\:*?"<>|]#', $folder);
    }

    public function test_without_author_names_folders_are_numbered_and_names_are_hidden(): void {
        $this->submit('Amira', 'Benali', 'Water cycle');
        $this->submit('Tom', 'Hart', 'Rivers');
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/workshop:viewallsubmissions', CAP_ALLOW, $roleid, $this->workshop->context->id);
        assign_capability('report/workshopdownload:view', CAP_ALLOW, $roleid, $this->workshop->context->id);
        $marker = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($marker->id, $this->course->id, $roleid);
        $this->setUser($marker);

        $archive = new archive($this->workshop);
        $this->assertFalse($archive->shows_names());
        $paths = $this->paths($archive);
        $this->assertContains('Submission 1/submission.html', $paths);
        $this->assertContains('Submission 2/submission.html', $paths);
        $files = $archive->files();
        $all = $files['submissions.csv'][0];
        foreach ($paths as $path) {
            if (str_ends_with($path, '.html')) {
                $all .= $files[$path][0];
            }
        }
        $this->assertStringNotContainsString('Benali', $all);
        $this->assertStringNotContainsString('Hart', $all);
        $this->assertStringContainsString('Water cycle', $all);
    }

    public function test_html_page_shows_the_text_with_local_images(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water <b>cycle</b>', [
            'content' => '<p>Rain falls.</p><img src="@@PLUGINFILE@@/chart%201.png" alt="Chart">',
            'contentformat' => FORMAT_HTML,
        ]);
        $this->attach($id, 'submission_content', 'chart 1.png', 'PNG');
        $this->attach($id, 'submission_attachment', 'essay.pdf', 'PDF');

        $files = (new archive($this->workshop))->files();
        $pages = array_filter($files, fn($k) => str_ends_with($k, 'submission.html'), ARRAY_FILTER_USE_KEY);
        $this->assertCount(1, $pages);
        $html = reset($pages)[0];
        $this->assertStringContainsString('<p>Rain falls.</p>', $html);
        $this->assertStringContainsString('src="files/chart%201.png"', $html);
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $html);
        $this->assertStringContainsString('<html lang="en">', $html);
        $this->assertStringContainsString('Water &lt;b&gt;cycle&lt;/b&gt;', $html);
        $this->assertStringContainsString('Amira Benali', $html);
        $this->assertStringContainsString('href="attachments/essay.pdf"', $html);
    }

    public function test_csv_lists_every_submission_with_grade_and_assessments(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water cycle', ['grade' => 50.0]);
        $this->submit('Tom', 'Hart', 'Rivers');
        $reviewer = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $generator->create_assessment($id, $reviewer->id, ['grade' => 50.0]);
        // Allocated but not assessed yet: no grade.
        $generator->create_assessment($id, $this->teacher->id);

        $csv = (new archive($this->workshop))->files()['submissions.csv'][0];
        $lines = explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv)));
        $rows = array_map(fn($line) => str_getcsv($line, ',', '"', ''), $lines);

        $this->assertSame(
            ['Folder', 'Author', 'Title', 'Last modified', 'Grade for submission (out of 80)', 'Assessments received'],
            $rows[0]
        );
        $this->assertCount(3, $rows);
        $amira = array_values(array_filter($rows, fn($r) => $r[2] === 'Water cycle'))[0];
        $this->assertSame('Benali Amira - Water cycle', $amira[0]);
        $this->assertSame('Amira Benali', $amira[1]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $amira[3]);
        $this->assertSame('40.00', $amira[4]);
        $this->assertSame('1', $amira[5]);
        $tom = array_values(array_filter($rows, fn($r) => $r[2] === 'Rivers'))[0];
        $this->assertSame('', $tom[4]);
        $this->assertSame('0', $tom[5]);
    }

    public function test_csv_cells_that_start_a_formula_are_made_text(): void {
        $this->submit('Amira', '+Benali', '=HYPERLINK("http://x.test","Click")', ['grade' => 50.0]);

        $csv = (new archive($this->workshop))->files()['submissions.csv'][0];
        $rows = array_map(fn($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv)));
        $this->assertSame("'=HYPERLINK(\"http://x.test\",\"Click\")", $rows[1][2]);
        $this->assertSame('Amira +Benali', $rows[1][1]);
        $this->assertStringStartsWith("'+Benali", $rows[1][0]);
        $this->assertSame('40.00', $rows[1][4]);
    }

    public function test_grade_override_wins(): void {
        $this->submit('Amira', 'Benali', 'Water cycle', ['grade' => 50.0, 'gradeover' => 100.0]);

        $csv = (new archive($this->workshop))->files()['submissions.csv'][0];
        $this->assertStringContainsString('80.00', $csv);
    }

    public function test_group_limits_the_submissions(): void {
        [$amira] = $this->submit('Amira', 'Benali', 'Water cycle');
        $this->submit('Tom', 'Hart', 'Rivers');
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $amira->id]);

        $archive = new archive($this->workshop, $group->id);
        $this->assertSame(1, $archive->summary()->submissions);
        $this->assertContains('Benali Amira - Water cycle/submission.html', $this->paths($archive));
    }

    public function test_summary_counts_files_and_bytes(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water cycle');
        $this->attach($id, 'submission_attachment', 'essay.pdf', str_repeat('x', 1000));
        $this->attach($id, 'submission_content', 'chart.png', str_repeat('y', 24));
        $this->submit('Tom', 'Hart', 'Rivers');

        $summary = (new archive($this->workshop))->summary();
        $this->assertSame(2, $summary->submissions);
        $this->assertSame(2, $summary->files);
        $this->assertSame(1024, $summary->bytes);
    }

    public function test_empty_workshop_has_only_the_csv(): void {
        $archive = new archive($this->workshop);
        $this->assertSame(0, $archive->summary()->submissions);
        $this->assertSame(['submissions.csv'], $this->paths($archive));
    }

    public function test_zip_file_holds_every_entry(): void {
        [, $id] = $this->submit('Amira', 'Benali', 'Water cycle');
        $this->attach($id, 'submission_attachment', 'essay.pdf', 'PDF');

        $archive = new archive($this->workshop);
        $path = $archive->write(make_request_directory());
        $names = array_map(fn($f) => $f->pathname, get_file_packer('application/zip')->list_files($path));
        sort($names);
        $this->assertSame($this->paths($archive), $names);
        $this->assertSame('workshop-' . $this->cm->id . '-submissions.zip', basename($path));
    }

    public function test_download_is_logged(): void {
        $this->submit('Amira', 'Benali', 'Water cycle');
        $sink = $this->redirectEvents();

        (new archive($this->workshop))->log_download();

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(event\submissions_downloaded::class, $event);
        $this->assertEquals($this->workshop->context, $event->get_context());
        $this->assertSame(1, $event->other['submissions']);
        $this->assertSame(0, $event->other['groupid']);
        $this->assertStringContainsString('1 submissions', $event->get_description());
    }
}
