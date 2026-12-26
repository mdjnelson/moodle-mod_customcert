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
 * Email certificate renderable.
 *
 * @package    mod_customcert
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\output;

use context_module;
use mod_customcert\service\email_customisation;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Email certificate renderable.
 *
 * @copyright  2017 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_certificate implements renderable, templatable {
    /**
     * @var bool Are we emailing the student?
     */
    public bool $isstudent;

    /**
     * @var string The name of the user who owns the certificate.
     */
    public string $userfullname;

    /**
     * @var string The course short name.
     */
    public string $courseshortname;

    /**
     * @var string The course full name.
     */
    public string $coursefullname;

    /**
     * @var string The certificate name.
     */
    public string $certificatename;

    /**
     * @var int The course module id.
     */
    public int $cmid;

    /**
     * @var string[] The customised message templates in order of precedence, the first with content replaces
     *     the greeting, body and footer.
     */
    public array $custommessages;

    /**
     * @var array The values for the placeholders of a customised message, see {@see email_customisation::render()}.
     */
    public array $customvalues;

    /**
     * Constructor.
     *
     * @param bool $isstudent Are we emailing the student?
     * @param string $userfullname The name of the user who owns the certificate.
     * @param string $courseshortname The short name of the course.
     * @param string $coursefullname The full name of the course.
     * @param string $certificatename The name of the certificate.
     * @param int $cmid The course module id.
     * @param string[] $custommessages The customised message templates, in order of precedence.
     * @param array $customvalues The values for the placeholders of a customised message.
     */
    public function __construct(
        bool $isstudent,
        string $userfullname,
        string $courseshortname,
        string $coursefullname,
        string $certificatename,
        int $cmid,
        array $custommessages = [],
        array $customvalues = []
    ) {
        $this->isstudent = $isstudent;
        $this->userfullname = $userfullname;
        $this->courseshortname = $courseshortname;
        $this->coursefullname = $coursefullname;
        $this->certificatename = $certificatename;
        $this->cmid = $cmid;
        $this->custommessages = $custommessages;
        $this->customvalues = $customvalues;
    }

    #[\Override]
    public function export_for_template(renderer_base $renderer): stdClass {
        $data = new stdClass();

        // Used for the body text.
        $info = new stdClass();
        $info->userfullname = $this->userfullname;
        $info->certificatename = $this->certificatename;
        $info->courseshortname = $this->courseshortname;
        $info->coursefullname = $this->coursefullname;
        $info->emailcertificatelink = new moodle_url('/mod/customcert/view.php', ['id' => $this->cmid]);

        if ($this->isstudent) {
            $info->emailcertificatelinktext = get_string('emailstudentcertificatelinktext', 'customcert');
            $data->emailgreeting = get_string('emailstudentgreeting', 'customcert', $this->userfullname);
            $data->emailbody = get_string('emailstudentbody', 'customcert', $info);
            $data->emailbodyplaintext = get_string('emailstudentbodyplaintext', 'customcert', $info);
            $data->emailfooter = get_string('emailstudentfooter', 'customcert', $info);
        } else {
            $info->emailcertificatelinktext = get_string('emailnonstudentcertificatelinktext', 'customcert');
            $data->emailgreeting = get_string('emailnonstudentgreeting', 'customcert');
            $data->emailbody = get_string('emailnonstudentbody', 'customcert', $info);
            $data->emailbodyplaintext = get_string('emailnonstudentbodyplaintext', 'customcert', $info);
            $data->emailfooter = get_string('emailnonstudentfooter', 'customcert', $info);
        }

        if ($this->custommessages) {
            $context = context_module::instance($this->cmid);
            foreach ($this->custommessages as $template) {
                $plaintext = email_customisation::render($template, $this->customvalues, false, $context);

                // A message with no content in the recipient's language is skipped in favour of the next one.
                if (trim($plaintext) !== '') {
                    // Use the existing template variables so that theme overrides of the email templates respect the message.
                    $data->emailgreeting = '';
                    $data->emailbody = email_customisation::render($template, $this->customvalues, true, $context);
                    // Moodle converts the text part of an email from HTML, so escape it to keep it as entered.
                    $data->emailbodyplaintext = htmlspecialchars($plaintext, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $data->emailfooter = '';
                    break;
                }
            }
        }

        return $data;
    }
}
