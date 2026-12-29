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

/**
 * Contains class used to prepare a verification result for display.
 *
 * @package   mod_customcert
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\output;

use context_module;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Class to prepare a verification result for display.
 *
 * @package   mod_customcert
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_certificate_result implements renderable, templatable {
    /**
     * @var string The URL to the user's profile.
     */
    public string $userprofileurl;

    /**
     * @var string The user's fullname.
     */
    public string $userfullname;

    /**
     * @var string The URL to the course page.
     */
    public string $courseurl;

    /**
     * @var string The course's fullname.
     */
    public string $coursefullname;

    /**
     * @var string The certificate's name.
     */
    public string $certificatename;

    /**
     * @var string|null The certificate's expiry date (optional).
     */
    public ?string $expiry = null;

    /**
     * @var string|null The expiry status: 'ok', 'expire-soon', 'expired', 'unavailable', or null when the
     *      certificate has no expiry element.
     */
    public ?string $expirystatus = null;

    /**
     * @var string The stored code of the issued certificate, empty when the result does not have one.
     */
    public string $code = '';

    /**
     * @var int The certificate's issue date.
     */
    public int $timeissuecreated;

    /**
     * Constructor.
     *
     * @param stdClass $result
     */
    public function __construct(stdClass $result) {
        $cm = get_coursemodule_from_instance('customcert', $result->certificateid);
        $context = context_module::instance($cm->id);

        $this->userprofileurl = new moodle_url('/user/view.php', ['id' => $result->userid,
            'course' => $result->courseid]);
        $this->userfullname = fullname($result);
        $this->courseurl = new moodle_url('/course/view.php', ['id' => $result->courseid]);
        $this->coursefullname = format_string($result->coursefullname, true, ['context' => $context]);
        $this->certificatename = format_string($result->certificatename, true, ['context' => $context]);
        $this->timeissuecreated = $result->timecreated;
        $this->code = (string)($result->code ?? '');

        if (property_exists($result, 'expiry')) {
            $this->expiry = $result->expiry;
        } else if (property_exists($result, 'id') && class_exists('\customcertelement_expiry\element')) {
            $details = \customcertelement_expiry\element::get_expiry_details(
                (int)$result->certificateid,
                (int)$result->userid,
                (int)$result->id
            );
            $this->expiry = $details['html'] ?? null;
            $this->expirystatus = $details['status'] ?? null;
        }
    }

    #[\Override]
    public function export_for_template(renderer_base $output): stdClass {
        $result = new stdClass();
        $result->userprofileurl = $this->userprofileurl;
        $result->userfullname = $this->userfullname;
        $result->coursefullname = $this->coursefullname;
        $result->courseurl = $this->courseurl;
        $result->certificatename = $this->certificatename;
        $result->timeissuecreated = $this->timeissuecreated;
        $result->code = $this->code;
        $result->hascode = '' !== $this->code;

        if (!empty($this->expiry)) {
            $result->expiry = $this->expiry;
        }
        $result->hasexpirystatus = $this->expirystatus !== null;
        $result->expired = $this->expirystatus === 'expired';
        $result->expiresoon = $this->expirystatus === 'expire-soon';
        $result->notexpired = $this->expirystatus === 'ok';
        $result->expiryunavailable = $this->expirystatus === 'unavailable';

        return $result;
    }
}
