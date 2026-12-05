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

namespace report_workshopdownload\event;

/**
 * A teacher downloaded the submissions of a workshop.
 *
 * @property-read array $other {
 *      - int groupid: group the download was limited to, 0 for all.
 *      - int submissions: how many submissions the zip held.
 * }
 * @package    report_workshopdownload
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submissions_downloaded extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsubmissionsdownloaded', 'report_workshopdownload');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        $group = $this->other['groupid'] ? " for group id '{$this->other['groupid']}'" : '';
        return "The user with id '$this->userid' downloaded {$this->other['submissions']} submissions$group " .
            "of the workshop with course module id '$this->contextinstanceid'.";
    }

    /**
     * Where to see it.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/report/workshopdownload/index.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the data.
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE.');
        }
        if (!isset($this->other['groupid']) || !isset($this->other['submissions'])) {
            throw new \coding_exception('groupid and submissions must be set in other.');
        }
    }

    /**
     * Mapping of other for backup and restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
