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
 * Handles verifying the code for a certificate.
 *
 * @package   mod_customcert
 * @copyright 2017 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This file does not need require_login because capability to verify can be granted to guests.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once('../../config.php');

use mod_customcert\helper;
use mod_customcert\output\verify_certificate_results;
use mod_customcert\page_helper;
use mod_customcert\verify_certificate_form;

$contextid = optional_param('contextid', context_system::instance()->id, PARAM_INT);
$code = optional_param('code', '', PARAM_ALPHANUMEXT); // The code for the certificate we are verifying.
$qrcode = optional_param('qrcode', false, PARAM_BOOL);

$context = context::instance_by_id($contextid);

$pageurl = new moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => $contextid]);

if ('' !== $code) {
    $pageurl->param('code', $code);
}

if ($context->contextlevel != CONTEXT_SYSTEM) {
    $cm = get_coursemodule_from_id('customcert', $context->instanceid, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $customcert = $DB->get_record('customcert', ['id' => $cm->instance], '*', MUST_EXIST);

    // Check if we are allowing anyone to verify, if so, no need to check login, or permissions.
    if (!$customcert->verifyany) {
        require_login($course, false, $cm);
        require_capability('mod/customcert:verifycertificate', $context);
    } else {
        $PAGE->set_cm($cm, $course);
    }

    $title = $customcert->name;
    $checkallofsite = false;
} else {
    $title = $SITE->fullname;
    $checkallofsite = true;
}

// Verification can be public, so do not use the template management navigation.
page_helper::page_setup($pageurl, $context, $title, false);
$PAGE->activityheader->set_attrs(['hidecompletion' => true,
            'description' => '']);

if ($context->contextlevel == CONTEXT_SYSTEM) {
    $PAGE->navbar->add(get_string('verifycertificate', 'customcert'));
}

if ($checkallofsite) {
    // If the 'verifyallcertificates' is not set and the user does not have the capability 'mod/customcert:verifyallcertificates'
    // then show them a message letting them know they can not proceed.
    $verifyallcertificates = get_config('customcert', 'verifyallcertificates');
    $canverifyallcertificates = has_capability('mod/customcert:verifyallcertificates', $context);
    if (!$verifyallcertificates && !$canverifyallcertificates) {
        echo $OUTPUT->header();
        echo html_writer::start_div('mod_customcert-verify');
        echo $OUTPUT->heading(get_string('verifycertificate', 'customcert'), 2);
        echo $OUTPUT->notification(get_string('cannotverifyallcertificates', 'customcert'));
        echo html_writer::end_div();
        echo $OUTPUT->footer();
        exit();
    }
}

$form = new verify_certificate_form($pageurl);
if ($form->is_submitted()) {
    // A submission is looked up with the code it validated, never with a code left in the form's action URL. A missing or
    // unusable code is reported on the field instead.
    $code = $form->get_data()->code ?? '';
}

if ('' !== $code) {
    $result = new stdClass();
    $result->issues = [];

    $userfields = helper::get_all_user_name_fields('u');
    $sql = "SELECT ci.id, u.id as userid, $userfields, co.id as courseid,
                   co.fullname as coursefullname, c.id as certificateid,
                   c.name as certificatename, c.verifyany, ci.code, ci.timecreated
              FROM {customcert} c
              JOIN {customcert_issues} ci
                ON c.id = ci.customcertid
              JOIN {course} co
                ON c.course = co.id
              JOIN {user} u
                ON ci.userid = u.id
             WHERE ci.code = :code";

    if ($checkallofsite) {
        // Only people with the capability to verify all the certificates can verify any.
        if (!$canverifyallcertificates) {
            $sql .= " AND c.verifyany = 1";
        }
        $params = ['code' => $code];
    } else {
        $sql .= " AND c.id = :customcertid";
        $params = ['code' => $code, 'customcertid' => $customcert->id];
    }

    // It is possible (though unlikely) that there is the same code for issued certificates.
    if ($issues = $DB->get_records_sql($sql, $params)) {
        $result->success = true;
        $result->issues = $issues;
    } else {
        // Can't find it, let's say it's not verified.
        $result->success = false;
    }
} else if ($qrcode) {
    // The form is not shown for QR codes, so there is no way to supply a missing or invalid code.
    $result = new stdClass();
    $result->success = false;
    $result->issues = [];
    $result->nocode = true;
}

echo $OUTPUT->header();
echo html_writer::start_div('mod_customcert-verify');
echo $OUTPUT->heading(get_string('verifycertificate', 'customcert'), 2);
// Don't show the form if we are coming from a QR code.
if (!$qrcode) {
    echo html_writer::tag('p', get_string(
        'verifycertificateinstructions',
        'customcert',
        format_string($SITE->fullname, true, ['context' => context_system::instance()])
    ), ['class' => 'mod_customcert-verify-instructions']);
    $form->set_data(['code' => $code]);
    $form->display();
}
if (isset($result)) {
    $renderer = $PAGE->get_renderer('mod_customcert');
    $tryagainurl = null;
    if ($qrcode) {
        $tryagainurl = (new moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => $contextid]))->out(false);
    }
    $result = new verify_certificate_results($result, $tryagainurl);
    echo $renderer->render($result);
}
echo html_writer::end_div();
echo $OUTPUT->footer();
