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
 * Contains class used to prepare verification results for display.
 *
 * @package   mod_customcert
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\output;

use context_system;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Class to prepare verification results for display.
 *
 * @package   mod_customcert
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_certificate_results implements renderable, templatable {
    /**
     * @var bool Was the code successfully verified?
     */
    public bool $success;

    /**
     * @var string The message to display.
     */
    public string $message;

    /**
     * @var array The certificates issued with the matching code.
     */
    public array $issues;

    /**
     * @var string|null The URL to try another code, shown when the form is not displayed.
     */
    public ?string $tryagainurl = null;

    /**
     * @var bool Whether a code was expected, as the form is not shown, but none was supplied.
     */
    public bool $nocode = false;

    /**
     * Constructor.
     *
     * @param stdClass $result The result, with nocode set when a code was expected but none was supplied.
     * @param string|null $tryagainurl The URL to try another code, when the form is not displayed.
     */
    public function __construct(stdClass $result, ?string $tryagainurl = null) {
        $this->success = $result->success;
        if ($this->success) {
            $this->message = get_string('verified', 'customcert');
        } else {
            $this->message = get_string('notverified', 'customcert');
        }
        $this->issues = $result->issues;
        $this->tryagainurl = $tryagainurl;
        $this->nocode = !empty($result->nocode);
    }

    #[\Override]
    public function export_for_template(renderer_base $output): stdClass {
        global $SITE;

        // Plain text, as Mustache escapes it.
        $sitename = html_entity_decode(
            strip_tags(format_string($SITE->fullname, true, ['context' => context_system::instance(), 'escape' => false])),
            ENT_QUOTES | ENT_HTML5
        );

        $result = new stdClass();
        $result->success = $this->success;
        $result->message = $this->message;
        $result->nocode = $this->nocode;
        $result->issues = [];
        $statuses = [];
        foreach ($this->issues as $issue) {
            $resultissue = new verify_certificate_result($issue);
            $result->issues[] = $resultissue->export_for_template($output);
            $statuses[] = $resultissue->expirystatus;
        }

        // A certificate was issued, which does not mean that it is currently valid. The outcome only says it is
        // when no match has expired or has an expiry date that is unavailable.
        $expired = count(array_keys($statuses, 'expired', true));
        $unconfirmed = count(array_keys($statuses, 'unavailable', true));
        $outcome = 'verified';
        if ($expired && $expired === count($statuses)) {
            $outcome = 'verifiedexpired';
        } else if ($unconfirmed && $unconfirmed === count($statuses)) {
            $outcome = 'verifiedunconfirmed';
        } else if ($expired) {
            $outcome = 'verifiedsomeexpired';
        } else if ($unconfirmed) {
            $outcome = 'verifiedsomeunconfirmed';
        }
        $result->attention = $outcome !== 'verified';
        if ($this->success) {
            $result->message = get_string($outcome, 'customcert');
            // The description is worded for one match or several, except when the matches differ, which means several.
            $description = $outcome . 'desc';
            if (in_array($outcome, ['verified', 'verifiedexpired', 'verifiedunconfirmed'], true)) {
                $description .= count($statuses) === 1 ? 'one' : 'many';
            }
            $result->description = get_string($description, 'customcert', $sitename);
        }
        $result->tryagainurl = $this->tryagainurl;

        return $result;
    }
}
