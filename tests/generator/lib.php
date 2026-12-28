<?php
// This file is part of the customcert module for Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Contains the class responsible for data generation during unit tests
 *
 * @package mod_customcert
 * @category test
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The class responsible for data generation during unit tests
 *
 * @package mod_customcert
 * @category test
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_customcert_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        $record = (object)(array)$record;

        $defaultsettings = [
            'requiredtime' => 0,
            'emailstudents' => 0,
            'notifystudents' => 0,
            'emailteachers' => 0,
            'emailothers' => '',
            'issueautomatically' => 0,
            'completionemailed' => 0,
            'protection' => '',
            'keeplocalcopy' => 0,
        ];

        foreach ($defaultsettings as $name => $value) {
            if (!isset($record->{$name})) {
                $record->{$name} = $value;
            }
        }

        return parent::create_instance($record, (array)$options);
    }

    /**
     * Creates an issue of a certificate for a user.
     *
     * The record is inserted directly, so a user may be given several issues of the same certificate, as
     * historical data can contain. No event is triggered and no notification is sent.
     *
     * @param array|stdClass $record Must contain cmid and userid, and may set the code, timecreated, emailed
     *     and studentemailed.
     * @return int The issue id.
     */
    public function create_issue($record): int {
        global $DB;

        $record = (object) $record;
        $cm = get_coursemodule_from_id('customcert', $record->cmid, 0, false, MUST_EXIST);

        return (int) $DB->insert_record('customcert_issues', (object) [
            'customcertid' => $cm->instance,
            'userid' => $record->userid,
            'code' => $record->code
                ?? \mod_customcert\service\certificate_issue_service::create()->generate_code((int)$cm->instance),
            'timecreated' => $record->timecreated ?? time(),
            'emailed' => $record->emailed ?? 0,
            'studentemailed' => $record->studentemailed ?? 0,
        ]);
    }
}
