<?php
// This file is part of Moodle - http://moodle.org/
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

declare(strict_types=1);

namespace mod_customcert\tests\fixtures;

use mod_customcert\service\template_repository;
use mod_customcert\template;
use stdClass;
use stored_file;

/**
 * Helpers for tests of the stored copies of generated certificates.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait stored_certificate_helpers {
    /**
     * Create a course with a certificate activity.
     *
     * @param bool $keeplocalcopy Whether the activity keeps copies of generated certificates.
     * @param stdClass|null $course An existing course, or null to create one.
     * @return stdClass The activity record, including its cmid.
     */
    protected function create_certificate(bool $keeplocalcopy = true, ?stdClass $course = null): stdClass {
        $course ??= $this->getDataGenerator()->create_course();

        return $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'keeplocalcopy' => (int)$keeplocalcopy,
        ]);
    }

    /**
     * Issue a certificate to a new user.
     *
     * @param stdClass $customcert The activity record.
     * @return array{0: stdClass, 1: int} The user and the issue id.
     */
    protected function issue_to_new_user(stdClass $customcert): array {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course, 'student');
        $issueid = $this->getDataGenerator()->get_plugin_generator('mod_customcert')
            ->create_issue(['cmid' => $customcert->cmid, 'userid' => $user->id]);

        return [$user, $issueid];
    }

    /**
     * Get the template of an activity.
     *
     * @param stdClass $customcert The activity record.
     * @return template
     */
    protected function get_template(stdClass $customcert): template {
        return template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
    }

    /**
     * Get the stored PDF of an issue, whichever activity it is in.
     *
     * @param int $issueid
     * @return stored_file|null
     */
    protected function get_stored_file(int $issueid): ?stored_file {
        global $DB;

        $records = $DB->get_records('files', [
            'component' => 'mod_customcert',
            'filearea' => 'issues',
            'itemid' => $issueid,
            'filename' => 'certificate.pdf',
        ]);
        $this->assertLessThanOrEqual(1, count($records));

        return $records ? get_file_storage()->get_file_by_id((int)reset($records)->id) : null;
    }

    /**
     * Count the stored certificate PDFs.
     *
     * @return int
     */
    protected function count_stored_files(): int {
        global $DB;

        return $DB->count_records('files', [
            'component' => 'mod_customcert',
            'filearea' => 'issues',
            'filename' => 'certificate.pdf',
        ]);
    }
}
