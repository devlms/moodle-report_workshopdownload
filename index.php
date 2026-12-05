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

/**
 * Download every submission of a workshop as one zip.
 *
 * @package    report_workshopdownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/workshop/locallib.php');

use report_workshopdownload\local\archive;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'workshop');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('report/workshopdownload:view', $context);
require_capability('mod/workshop:viewallsubmissions', $context);

$url = new moodle_url('/report/workshopdownload/index.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$title = get_string('downloadsubmissions', 'report_workshopdownload');
$PAGE->set_title(format_string($cm->name) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

$workshop = new workshop($DB->get_record('workshop', ['id' => $cm->instance], '*', MUST_EXIST), $cm, $course);

// Separate groups: a teacher without "access all groups" only gets their own groups.
$groupmode = groups_get_activity_groupmode($cm);
$groupid = (int) groups_get_activity_group($cm, true);
$ingroup = $groupmode != SEPARATEGROUPS || $groupid || has_capability('moodle/site:accessallgroups', $context);
$archive = new archive($workshop, $groupid);

if ($download && $ingroup) {
    require_sesskey();
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    $path = $archive->write(make_request_directory());
    $archive->log_download();
    $name = clean_filename(format_string($cm->name, true, ['context' => $context])) . ' submissions.zip';
    send_temp_file($path, $name);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
groups_print_activity_menu($cm, $url);

if (!$ingroup) {
    echo $OUTPUT->notification(get_string('nogroup', 'report_workshopdownload'), 'info', false);
} else if (!$archive->summary()->submissions) {
    echo $OUTPUT->notification(get_string('nosubmissions', 'report_workshopdownload'), 'info', false);
} else {
    $summary = $archive->summary();
    echo html_writer::tag('p', get_string('summary', 'report_workshopdownload', (object) [
        'submissions' => $summary->submissions,
        'files' => $summary->files,
        'size' => display_size($summary->bytes),
    ]), ['class' => 'fw-bold font-weight-bold']);
    echo html_writer::tag('p', get_string('intro', 'report_workshopdownload'));
    if (!$archive->shows_names()) {
        echo $OUTPUT->notification(get_string('withoutnames', 'report_workshopdownload'), 'info', false);
    }
    echo html_writer::link(
        new moodle_url($url, ['group' => $groupid, 'download' => 1, 'sesskey' => sesskey()]),
        $OUTPUT->pix_icon('t/download', '', 'moodle', ['class' => 'me-1 mr-1']) .
            get_string('download', 'report_workshopdownload'),
        ['class' => 'btn btn-primary']
    );
}

echo $OUTPUT->footer();
