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
 * Contains the class responsible for step definitions related to mod_customcert.
 *
 * @package   mod_customcert
 * @category  test
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * The class responsible for step definitions related to mod_customcert.
 *
 * @package mod_customcert
 * @category test
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_customcert extends behat_base {
    /**
     * Adds an element to the specified page of a template.
     *
     * phpcs:ignore
     * @Given /^I add the element "(?P<element_name>(?:[^"]|\\")*)" to page "(?P<page_number>\d+)" of the "(?P<template_name>(?:[^"]|\\")*)" certificate template$/
     * @param string $elementname
     * @param int $pagenum
     * @param string $templatename
     */
    public function i_add_the_element_to_the_certificate_template_page($elementname, $pagenum, $templatename) {
        global $DB;

        $template = $DB->get_record('customcert_templates', ['name' => $templatename], '*', MUST_EXIST);
        $page = $DB->get_record(
            'customcert_pages',
            ['templateid' => $template->id, 'sequence' => $pagenum],
            '*',
            MUST_EXIST
        );

        $this->execute('behat_forms::i_set_the_field_to', [$this->escape('element_' . $page->id),
            $this->escape($elementname)]);
        $this->execute('behat_forms::press_button', get_string('addelement', 'customcert'));
    }

    /**
     * Deletes an element from a specified page of a template.
     *
     * @Given /^I delete page "(?P<page_number>\d+)" of the "(?P<template_name>(?:[^"]|\\")*)" certificate template$/
     * @param int $pagenum
     * @param string $templatename
     */
    public function i_delete_the_certificate_page($pagenum, $templatename) {
        global $DB;

        $template = $DB->get_record('customcert_templates', ['name' => $templatename], '*', MUST_EXIST);
        $page = $DB->get_record(
            'customcert_pages',
            ['templateid' => $template->id, 'sequence' => $pagenum],
            '*',
            MUST_EXIST
        );

        $this->execute('behat_general::i_click_on_in_the', ['Delete page', 'link',
            $this->escape('#id_page_' . $page->id), 'css_element']);
        $this->execute('behat_forms::press_button', get_string('continue'));
    }

    /**
     * Verifies the certificate code for a user.
     *
     * @Given /^I verify the "(?P<certificate_name>(?:[^"]|\\")*)" certificate for the user "(?P<user_name>(?:[^"]|\\")*)"$/
     * @param string $certificatename
     * @param string $username
     */
    public function i_verify_the_custom_certificate_for_user($certificatename, $username) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $issue = $DB->get_record(
            'customcert_issues',
            ['userid' => $user->id, 'customcertid' => $certificate->id],
            '*',
            MUST_EXIST
        );

        $this->execute('behat_forms::i_set_the_field_to', [get_string('verificationcode', 'customcert'), $issue->code]);
        $this->execute('behat_forms::press_button', get_string('verify', 'customcert'));
        $this->execute('behat_general::assert_page_contains_text', get_string('verified', 'customcert'));
        $this->execute('behat_general::assert_page_not_contains_text', get_string('notverified', 'customcert'));
    }

    /**
     * Checks the code of the certificate issued to a user.
     *
     * @Then /^the code of "(?P<cert>(?:[^"]|\\")*)" issued to "(?P<user>(?:[^"]|\\")*)" should match "(?P<pattern>(?:[^"]|\\")*)"$/
     * @param string $certificatename
     * @param string $username
     * @param string $pattern A regular expression, without delimiters.
     */
    public function the_code_of_the_certificate_issued_to_user_should_match($certificatename, $username, $pattern) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $conditions = ['userid' => $user->id, 'customcertid' => $certificate->id];
        $code = $DB->get_field('customcert_issues', 'code', $conditions, MUST_EXIST);

        if (!preg_match('/' . $pattern . '/', $code)) {
            throw new \Behat\Mink\Exception\ExpectationException(
                "The code '{$code}' does not match '{$pattern}'",
                $this->getSession()
            );
        }
    }

    /**
     * Verifies the certificate code for a user.
     *
     * @Given /^I can not verify the "(?P<certificate_name>(?:[^"]|\\")*)" certificate for the user "(?P<user_name>(?:[^"]|\\")*)"$/
     * @param string $certificatename
     * @param string $username
     */
    public function i_can_not_verify_the_custom_certificate_for_user($certificatename, $username) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $issue = $DB->get_record(
            'customcert_issues',
            ['userid' => $user->id, 'customcertid' => $certificate->id],
            '*',
            MUST_EXIST
        );

        $this->execute('behat_forms::i_set_the_field_to', [get_string('verificationcode', 'customcert'), $issue->code]);
        $this->execute('behat_forms::press_button', get_string('verify', 'customcert'));
        $this->execute('behat_general::assert_page_contains_text', get_string('notverified', 'customcert'));
        $this->execute('behat_general::assert_page_not_contains_text', get_string('verified', 'customcert'));
    }

    /**
     * Directs the user to the URL for verifying a certificate.
     *
     * This has been created as we allow non-users to verify certificates and they can not navigate to
     * the page like a conventional user.
     *
     * @Given /^I visit the verification url for the "(?P<certificate_name>(?:[^"]|\\")*)" certificate$/
     * @param string $certificatename
     */
    public function i_visit_the_verification_url_for_custom_certificate($certificatename) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $template = $DB->get_record('customcert_templates', ['id' => $certificate->templateid], '*', MUST_EXIST);

        $url = new moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => $template->contextid]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url()));
    }

    /**
     * Directs the user to the QR code URL for verifying the certificate issued to a user.
     *
     * @Given /^I visit the QR code url for the "(?P<cert>(?:[^"]|\\")*)" certificate of the user "(?P<user>(?:[^"]|\\")*)"$/
     * @param string $cert
     * @param string $user
     */
    public function i_visit_the_qr_code_url_for_custom_certificate_of_user($cert, $user) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $cert], '*', MUST_EXIST);
        $userrecord = $DB->get_record('user', ['username' => $user], '*', MUST_EXIST);
        $issue = $DB->get_record(
            'customcert_issues',
            ['userid' => $userrecord->id, 'customcertid' => $certificate->id],
            '*',
            MUST_EXIST
        );

        $this->visit_qr_code_verification_url($certificate, $issue->code);
    }

    /**
     * Directs the user to the QR code URL for verifying a certificate with the given code.
     *
     * @Given /^I visit the QR code url for the "(?P<cert>(?:[^"]|\\")*)" certificate with the code "(?P<code>(?:[^"]|\\")*)"$/
     * @param string $cert
     * @param string $code
     */
    public function i_visit_the_qr_code_url_for_custom_certificate_with_code($cert, $code) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $cert], '*', MUST_EXIST);

        $this->visit_qr_code_verification_url($certificate, $code);
    }

    /**
     * Directs the user to the QR code URL for verifying a certificate, without a code.
     *
     * @Given /^I visit the QR code url for the "(?P<cert>(?:[^"]|\\")*)" certificate without a code$/
     * @param string $cert
     */
    public function i_visit_the_qr_code_url_for_custom_certificate_without_a_code($cert) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $cert], '*', MUST_EXIST);

        $this->visit_qr_code_verification_url($certificate, null);
    }

    /**
     * Visits the QR code verification URL of a certificate.
     *
     * @param \stdClass $certificate
     * @param string|null $code The code, or null to leave it out.
     */
    private function visit_qr_code_verification_url(\stdClass $certificate, ?string $code): void {
        global $DB;

        $template = $DB->get_record('customcert_templates', ['id' => $certificate->templateid], '*', MUST_EXIST);

        $params = ['contextid' => $template->contextid, 'qrcode' => 1];
        if ($code !== null) {
            $params['code'] = $code;
        }
        $url = new moodle_url('/mod/customcert/verify_certificate.php', $params);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Directs the user to the URL for verifying all certificates on the site.
     *
     * @Given /^I visit the verification url for the site$/
     */
    public function i_visit_the_verification_url_for_the_site() {
        $url = new moodle_url('/mod/customcert/verify_certificate.php');
        $this->getSession()->visit($this->locate_path($url->out_as_local_url()));
    }

    /**
     * Visits the manage templates page for the template of one certificate, while supplying
     * the contextid belonging to a different certificate, and asserts that the user is denied
     * access, since the authorisation must be checked against the template's own context.
     *
     * The mismatched tid/contextid combination cannot be produced by following links in the
     * UI, since every generated link always pairs a template's tid with its own contextid, so
     * the request is made directly. The resulting permission-denied page is an expected
     * outcome here rather than a test failure, so it is checked for and navigated away from
     * within this step, before Moodle's standard post-step check for unexpected error pages
     * runs.
     *
     * phpcs:ignore
     * @Given /^I should be denied access to the manage templates page for the "(?P<certificate_name>(?:[^"]|\\")*)" certificate using the context of the "(?P<other_certificate_name>(?:[^"]|\\")*)" certificate$/
     * @param string $certificatename the certificate whose template id (tid) will be used
     * @param string $othercertificatename the certificate whose context id will be supplied instead
     */
    public function i_should_be_denied_access_to_the_manage_templates_page_using_a_mismatched_context(
        $certificatename,
        $othercertificatename
    ) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $template = $DB->get_record('customcert_templates', ['id' => $certificate->templateid], '*', MUST_EXIST);

        $othercertificate = $DB->get_record('customcert', ['name' => $othercertificatename], '*', MUST_EXIST);
        $othertemplate = $DB->get_record('customcert_templates', ['id' => $othercertificate->templateid], '*', MUST_EXIST);

        $url = new moodle_url(
            '/mod/customcert/manage_templates.php',
            ['tid' => $template->id, 'contextid' => $othertemplate->contextid]
        );
        $this->getSession()->visit($this->locate_path($url->out_as_local_url()));

        $pagetext = $this->getSession()->getPage()->getText();
        $expected = get_string('nopermissions', 'error', get_string('customcert:manage', 'customcert'));
        $denied = strpos($pagetext, $expected) !== false;

        // Leave the error page before returning, so it is not treated as an unexpected failure.
        $this->getSession()->visit($this->locate_path((new moodle_url('/'))->out_as_local_url()));

        if (!$denied) {
            throw new \Behat\Mink\Exception\ExpectationException(
                'Expected the manage templates page to deny access using the mismatched context, ' .
                    'but it did not. Page text: ' . $pagetext,
                $this->getSession()
            );
        }
    }

    /**
     * Directs the current (possibly logged-out) user to the personal certificate download URL
     * for another user.
     *
     * Used to test that the certificate-issuance existence check cannot be probed before the
     * caller is authenticated.
     *
     * phpcs:ignore
     * @Given /^I attempt to download the personal certificate PDF for "(?P<user_name>(?:[^"]|\\")*)" in "(?P<certificate_name>(?:[^"]|\\")*)"$/
     * @param string $username
     * @param string $certificatename
     */
    public function i_attempt_to_download_the_personal_certificate_pdf_for($username, $certificatename) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        $url = new moodle_url(
            '/mod/customcert/my_certificates.php',
            ['downloadcert' => 1, 'certificateid' => $certificate->id, 'userid' => $user->id]
        );
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Visits the report download URL of a certificate issue, identified by its code, for a recipient.
     *
     * phpcs:ignore
     * @When /^I attempt to download the issue with code "(?P<code>(?:[^"]|\\")*)" for "(?P<user_name>(?:[^"]|\\")*)" in "(?P<certificate_name>(?:[^"]|\\")*)"$/
     * @param string $code
     * @param string $username
     * @param string $certificatename
     */
    public function i_attempt_to_download_the_issue_with_code_for($code, $username, $certificatename) {
        $this->getSession()->visit($this->locate_path($this->get_issue_download_url($code, $username, $certificatename)));
    }

    /**
     * Checks that the report download URL of a certificate issue is refused for a recipient.
     *
     * The error page is an expected outcome, so it is left before Moodle's check for unexpected error pages runs.
     *
     * phpcs:ignore
     * @Then /^the download of the issue with code "(?P<code>(?:[^"]|\\")*)" for "(?P<user_name>(?:[^"]|\\")*)" in "(?P<certificate_name>(?:[^"]|\\")*)" should be refused$/
     * @param string $code
     * @param string $username
     * @param string $certificatename
     */
    public function the_download_of_the_issue_with_code_for_should_be_refused($code, $username, $certificatename) {
        $this->getSession()->visit($this->locate_path($this->get_issue_download_url($code, $username, $certificatename)));
        $pagetext = $this->getSession()->getPage()->getText();
        $this->getSession()->visit($this->locate_path((new moodle_url('/'))->out_as_local_url()));

        if (strpos($pagetext, get_string('invalidrequest', 'error')) === false) {
            throw new ExpectationException('The download was not refused. Page text: ' . $pagetext, $this->getSession());
        }
    }

    /**
     * Checks how many distinct issues of a certificate a user has.
     *
     * phpcs:ignore
     * @Then /^"(?P<user_name>(?:[^"]|\\")*)" should have "(?P<count>\d+)" issues of "(?P<certificate_name>(?:[^"]|\\")*)"$/
     * @param string $username
     * @param int $count
     * @param string $certificatename
     * @throws ExpectationException
     */
    public function user_should_have_issues_of($username, $count, $certificatename) {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $actual = $DB->count_records('customcert_issues', ['customcertid' => $certificate->id, 'userid' => $user->id]);
        if ($actual != $count) {
            throw new ExpectationException("Expected {$count} issues for '{$username}', found {$actual}", $this->getSession());
        }
    }

    /**
     * Gets the report download URL of a certificate issue, identified by its code, for a recipient.
     *
     * @param string $code
     * @param string $username
     * @param string $certificatename
     * @return string The local URL.
     */
    private function get_issue_download_url(string $code, string $username, string $certificatename): string {
        global $DB;

        $certificate = $DB->get_record('customcert', ['name' => $certificatename], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('customcert', $certificate->id, 0, false, MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $issueid = $DB->get_field('customcert_issues', 'id', ['code' => $code], MUST_EXIST);

        $url = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id, 'downloadissue' => $user->id, 'issueid' => $issueid]);

        return $url->out_as_local_url(false);
    }

    /**
     * Checks that a user was sent the notification that their "download all issued certificates" archive is ready.
     *
     * phpcs:ignore
     * @Then /^"(?P<username>(?:[^"]|\\")*)" should have received the issued certificates download notification$/
     * @param string $username
     */
    public function should_have_received_the_issued_certificates_download_notification($username) {
        $this->get_issued_certificates_download_url($username);
    }

    /**
     * Visits the download link in the notification sent to a user when their archive of issued certificates is ready.
     *
     * phpcs:ignore
     * @When /^I follow the issued certificates download link sent to "(?P<username>(?:[^"]|\\")*)"$/
     * @param string $username
     */
    public function i_follow_the_issued_certificates_download_link_sent_to($username) {
        $url = new moodle_url($this->get_issued_certificates_download_url($username));
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Checks that the last response was a zip file.
     *
     * @Then /^the response should be a zip file$/
     */
    public function the_response_should_be_a_zip_file() {
        if (!$this->is_zip_response()) {
            throw new ExpectationException('The response is not a zip file', $this->getSession());
        }
    }

    /**
     * Visits the issued certificates report of an activity with extra URL parameters, e.g. to export it.
     *
     * phpcs:ignore
     * @When /^I visit the issued certificates report for "(?P<activity>(?:[^"]|\\")*)" with the parameters "(?P<params>(?:[^"]|\\")*)"$/
     * @param string $activity
     * @param string $params
     */
    public function i_visit_the_issued_certificates_report_with_parameters($activity, $params) {
        global $DB;

        $customcert = $DB->get_record('customcert', ['name' => $activity], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('customcert', $customcert->id, 0, false, MUST_EXIST);
        parse_str($params, $parsed);
        $url = new moodle_url('/mod/customcert/view.php', ['id' => $cm->id] + $parsed);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Checks the raw content of the last response, e.g. an exported report.
     *
     * @Then /^the response should contain "(?P<text>(?:[^"]|\\")*)"$/
     * @param string $text
     */
    public function the_response_should_contain($text) {
        if (strpos($this->getSession()->getPage()->getContent(), $text) === false) {
            throw new ExpectationException('The response does not contain "' . $text . '"', $this->getSession());
        }
    }

    /**
     * Checks the raw content of the last response does not include some text.
     *
     * @Then /^the response should not contain "(?P<text>(?:[^"]|\\")*)"$/
     * @param string $text
     */
    public function the_response_should_not_contain($text) {
        if (strpos($this->getSession()->getPage()->getContent(), $text) !== false) {
            throw new ExpectationException('The response contains "' . $text . '"', $this->getSession());
        }
    }

    /**
     * Checks a value in a row of the exported report, where the row is the only one with a cell matching the given text.
     *
     * phpcs:ignore
     * @Then /^the "(?P<row>(?:[^"]|\\")*)" row "(?P<column>(?:[^"]|\\")*)" column of the exported report should be "(?P<value>(?:[^"]|\\")*)"$/
     * @param string $row Text of a cell that identifies the row, e.g. a certificate code.
     * @param string $column The column header.
     * @param string $value The expected value of the cell, which may be empty.
     */
    public function the_row_column_of_the_exported_report_should_be($row, $column, $value) {
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $this->getSession()->getPage()->getContent()));
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $cells;
        }
        fclose($stream);

        $index = array_search($column, array_shift($rows) ?? [], true);
        if ($index === false) {
            throw new ExpectationException('The exported report has no "' . $column . '" column', $this->getSession());
        }
        $matches = array_filter($rows, fn($cells) => in_array($row, $cells, true));
        if (count($matches) !== 1) {
            throw new ExpectationException(
                'The exported report has ' . count($matches) . ' rows matching "' . $row . '", expected 1',
                $this->getSession()
            );
        }
        $actual = reset($matches)[$index] ?? null;
        if ($actual !== $value) {
            throw new ExpectationException(
                'The "' . $column . '" of the "' . $row . '" row is "' . $actual . '"',
                $this->getSession()
            );
        }
    }

    /**
     * Checks which users the latest queued "download all issued certificates" request is for.
     *
     * phpcs:ignore
     * @Then /^the queued issued certificates download should be for the users "(?P<usernames>(?:[^"]|\\")*)"$/
     * @param string $usernames Comma-separated usernames.
     */
    public function the_queued_issued_certificates_download_should_be_for_the_users($usernames) {
        global $DB;

        $tasks = $DB->get_records(
            'task_adhoc',
            ['classname' => '\\mod_customcert\\task\\generate_instance_certificates_download_task'],
            'id DESC',
            '*',
            0,
            1
        );
        if (!$tasks) {
            throw new ExpectationException('No download request has been queued', $this->getSession());
        }
        $userids = json_decode(reset($tasks)->customdata)->userids;
        $actual = array_column($DB->get_records_list('user', 'id', $userids, '', 'id, username'), 'username');
        $expected = array_map('trim', explode(',', $usernames));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new ExpectationException(
                'The download request is for "' . implode(',', $actual) . '"',
                $this->getSession()
            );
        }
    }

    /**
     * Checks that the current user is refused the download link in the notification sent to a user.
     *
     * Being refused is the expected outcome here rather than a test failure, so it is checked for and navigated
     * away from within this step, before Moodle's standard post-step check for unexpected error pages runs.
     *
     * phpcs:ignore
     * @Then /^the issued certificates download link sent to "(?P<username>(?:[^"]|\\")*)" should be refused$/
     * @param string $username
     */
    public function the_issued_certificates_download_link_sent_to_should_be_refused($username) {
        $url = new moodle_url($this->get_issued_certificates_download_url($username));
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $refused = !$this->is_zip_response()
            && strpos($this->getSession()->getPage()->getText(), get_string('filenotfound', 'error')) !== false;

        // Leave the error page before returning, so it is not treated as an unexpected failure.
        $this->getSession()->visit($this->locate_path((new moodle_url('/'))->out_as_local_url()));

        if (!$refused) {
            throw new ExpectationException('The download link was not refused', $this->getSession());
        }
    }

    /**
     * Whether the last response was a zip file, judged by its content type and content.
     *
     * @return bool
     */
    private function is_zip_response(): bool {
        $headers = array_change_key_case($this->getSession()->getResponseHeaders(), CASE_LOWER);
        $contenttype = implode(',', (array) ($headers['content-type'] ?? []));

        return stripos($contenttype, 'zip') !== false
            && strncmp($this->getSession()->getPage()->getContent(), 'PK', 2) === 0;
    }

    /**
     * Gets the download link from the latest "archive is ready" notification sent to a user.
     *
     * @param string $username
     * @return string The link.
     * @throws ExpectationException If the user was not sent the notification.
     */
    private function get_issued_certificates_download_url(string $username): string {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        // The subject is a text column, which databases such as PostgreSQL cannot compare directly.
        $notifications = $DB->get_records_select(
            'notifications',
            'useridto = :userid AND ' . $DB->sql_compare_text('subject', 255) . ' = ' . $DB->sql_compare_text(':subject', 255),
            [
                'userid' => $user->id,
                'subject' => get_string('downloadallissuedcertificatesreadysubject', 'customcert'),
            ],
            'id DESC',
            'id, contexturl',
            0,
            1
        );
        if (!$notifications || empty(reset($notifications)->contexturl)) {
            throw new ExpectationException("'$username' was not sent a download notification", $this->getSession());
        }

        return reset($notifications)->contexturl;
    }
}
