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

namespace mod_customcert;

use advanced_testcase;
use context_module;
use context_system;
use mod_customcert\output\verify_certificate_result;
use mod_customcert\output\verify_certificate_results;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use stdClass;

/**
 * Tests the output of the certificate verification page.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\output\verify_certificate_result::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\output\verify_certificate_results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_customcert\verify_certificate_form::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_expiry\element::class, 'get_expiry_status')]
final class verify_certificate_output_test extends advanced_testcase {
    /** @var int The frozen time used by the expiry tests. */
    private const NOW = 1_800_000_000;

    /**
     * Create an issue whose expiry state is as given, relative to the frozen clock, which expires 30 days after it is awarded.
     *
     * @param string $state One of 'none' (no expiry element), 'ok', 'expire-soon', 'expired' or 'unavailable'.
     * @return stdClass The issue as returned by the verification query.
     */
    private function create_issue_with_state(string $state): stdClass {
        $payload = [
            'dateitem' => '-13',
            'intervalvalue' => 30,
            'intervalunit' => 'days',
            'dateformat' => 'strftimedate',
            'startfrom' => '-1',
        ];
        $awarded = match ($state) {
            'expire-soon' => self::NOW - (20 * DAYSECS),
            'expired' => self::NOW - (31 * DAYSECS),
            default => self::NOW,
        };
        if ($state === 'none') {
            $payload = null;
        } else if ($state === 'unavailable') {
            $payload['startfrom'] = 'coursecomplete';
        }

        $issue = $this->create_issue($payload, $awarded);
        $this->setTimezone('UTC', 'UTC');
        $this->mock_clock_with_frozen(self::NOW);

        return $issue;
    }

    /**
     * Create a certificate, optionally with an expiry element, and issue it to a new user.
     *
     * @param array|null $expirypayload The expiry element payload, or null for a certificate without an expiry element.
     * @param int|null $awarded The time the certificate was awarded, or null for now.
     * @param string $code The stored code of the issue.
     * @return stdClass The issue as returned by the verification query.
     */
    private function create_issue(?array $expirypayload = null, ?int $awarded = null, string $code = 'ABCD1234EF'): stdClass {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Computing 101']);
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'name' => 'Hello world certificate',
        ]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Mark', 'lastname' => 'Smith']);

        if ($expirypayload !== null) {
            $template = $DB->get_record(
                'customcert_templates',
                ['contextid' => context_module::instance($customcert->cmid)->id]
            );
            $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$template->id));
            $pageid = template_service::create()->add_page($template);
            $DB->insert_record('customcert_elements', (object)[
                'name' => 'Expiry',
                'element' => 'expiry',
                'pageid' => $pageid,
                'data' => json_encode($expirypayload),
                'sequence' => element_helper::get_element_sequence($pageid),
                'timecreated' => time(),
            ]);
        }

        $issueid = $DB->insert_record('customcert_issues', (object)[
            'customcertid' => $customcert->id,
            'userid' => $user->id,
            'code' => $code,
            'emailed' => 0,
            'timecreated' => $awarded ?? time(),
        ]);

        $userfields = helper::get_all_user_name_fields('u');

        // The same query as verify_certificate.php.
        return $DB->get_record_sql(
            "SELECT ci.id, u.id as userid, $userfields, co.id as courseid,
                    co.fullname as coursefullname, c.id as certificateid,
                    c.name as certificatename, c.verifyany, ci.code, ci.timecreated
               FROM {customcert} c
               JOIN {customcert_issues} ci ON c.id = ci.customcertid
               JOIN {course} co ON c.course = co.id
               JOIN {user} u ON ci.userid = u.id
              WHERE ci.id = :id",
            ['id' => $issueid]
        );
    }

    /**
     * Render the verification results for the issues.
     *
     * @param stdClass[] $issues
     * @return string
     */
    private function render_results(array $issues): string {
        global $PAGE;

        $result = new stdClass();
        $result->success = !empty($issues);
        $result->issues = $issues;

        $PAGE->set_url('/mod/customcert/verify_certificate.php');
        $PAGE->set_context(context_system::instance());

        return $PAGE->get_renderer('mod_customcert')->render(new verify_certificate_results($result));
    }

    /**
     * Data provider for the expiry states.
     *
     * @return array
     */
    public static function expiry_state_provider(): array {
        return [
            'no expiry element' => ['none', null],
            'not expired' => ['ok', 'ok'],
            'expires soon' => ['expire-soon', 'expire-soon'],
            'expired' => ['expired', 'expired'],
            'expiry date unavailable' => ['unavailable', 'unavailable'],
        ];
    }

    /**
     * The expiry state of an issue follows the expiry element.
     *
     * @param string $state
     * @param string|null $expectedstatus
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('expiry_state_provider')]
    public function test_expiry_states(string $state, ?string $expectedstatus): void {
        global $PAGE;

        $issue = $this->create_issue_with_state($state);
        $exported = (new verify_certificate_result($issue))->export_for_template($PAGE->get_renderer('mod_customcert'));

        $this->assertSame($expectedstatus !== null, $exported->hasexpirystatus);
        $this->assertSame($expectedstatus === 'expired', $exported->expired);
        $this->assertSame($expectedstatus === 'expire-soon', $exported->expiresoon);
        $this->assertSame($expectedstatus === 'ok', $exported->notexpired);
        $this->assertSame($expectedstatus === 'unavailable', $exported->expiryunavailable);
        $this->assertSame(in_array($expectedstatus, ['ok', 'expire-soon', 'expired'], true), !empty($exported->expiry));
    }

    /**
     * Data provider for the expiry status of an expiry date at, and around, the boundaries.
     *
     * @return array
     */
    public static function expiry_boundary_provider(): array {
        return [
            'one second after expiry' => [-1, 'expired'],
            'at the expiry time' => [0, 'expire-soon'],
            'one second before expiry' => [1, 'expire-soon'],
            'one second inside 14 days' => [(14 * DAYSECS) - 1, 'expire-soon'],
            'exactly 14 days' => [14 * DAYSECS, 'ok'],
            'one second outside 14 days' => [(14 * DAYSECS) + 1, 'ok'],
        ];
    }

    /**
     * The expiry status is calculated from the clock, so the boundaries are exact.
     *
     * @param int $secondsleft The seconds between the frozen time and the expiry date.
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('expiry_boundary_provider')]
    public function test_expiry_status_boundaries(int $secondsleft, string $expected): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);

        $this->assertSame($expected, \customcertelement_expiry\element::get_expiry_status(self::NOW + $secondsleft));
    }

    /**
     * An issue expiring at the frozen time, calculated from its award date, is not yet expired, but one second later is.
     */
    public function test_expiry_of_an_issue_at_the_boundary(): void {
        global $PAGE;

        $payload = [
            'dateitem' => '-13',
            'intervalvalue' => 30,
            'intervalunit' => 'days',
            'dateformat' => 'strftimedate',
            'startfrom' => '-1',
        ];
        $renderer = $PAGE->get_renderer('mod_customcert');

        foreach ([[0, 'expiresoon'], [1, 'expired']] as [$extra, $flag]) {
            $issue = $this->create_issue($payload, self::NOW - (30 * DAYSECS) - $extra);
            $this->setTimezone('UTC', 'UTC');
            $this->mock_clock_with_frozen(self::NOW);

            $exported = (new verify_certificate_result($issue))->export_for_template($renderer);

            $this->assertTrue($exported->$flag);
        }
    }

    /**
     * Each state shows its own wording, and an unknown expiry is not presented as current.
     */
    public function test_expiry_state_text(): void {
        $html = $this->render_results([$this->create_issue_with_state('ok')]);
        $this->assertStringContainsString(get_string('expirystatusvalid', 'customcert'), $html);
        $this->assertStringContainsString('<dt>' . get_string('expirydate', 'customcert') . '</dt>', $html);

        $html = $this->render_results([$this->create_issue_with_state('expire-soon')]);
        $this->assertStringContainsString(get_string('expirystatussoon', 'customcert'), $html);

        $html = $this->render_results([$this->create_issue_with_state('expired')]);
        $this->assertStringContainsString(get_string('expirystatusexpired', 'customcert'), $html);
        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString(get_string('verifiedexpired', 'customcert'), $html);
        $this->assertStringContainsString(get_string('verifiedexpireddescone', 'customcert', get_site()->fullname), $html);

        $html = $this->render_results([$this->create_issue_with_state('unavailable')]);
        $this->assertStringContainsString(get_string('expirystatusunavailable', 'customcert'), $html);
        $this->assertStringContainsString(get_string('expiryunavailabledesc', 'customcert'), $html);
        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString(get_string('verifiedunconfirmed', 'customcert'), $html);
        $this->assertStringContainsString(get_string('verifiedunconfirmeddescone', 'customcert', get_site()->fullname), $html);
        $this->assertStringNotContainsString('alert-success', $html);
        $this->assertStringNotContainsString(get_string('expirystatusvalid', 'customcert'), $html);
        $this->assertStringNotContainsString('<dt>' . get_string('expirydate', 'customcert') . '</dt>', $html);

        $html = $this->render_results([$this->create_issue_with_state('none')]);
        $this->assertStringContainsString('alert-success', $html);
        $this->assertStringNotContainsString('<dt>' . get_string('expirydate', 'customcert') . '</dt>', $html);
        $this->assertStringNotContainsString(get_string('expirystatusunavailable', 'customcert'), $html);
    }

    /**
     * Data provider for the states of the certificates matching a code, and the outcome they give.
     *
     * @return array
     */
    public static function outcome_provider(): array {
        $verified = ['Verified', 'A matching certificate was issued by %s.'];
        $verifiedmany = ['Verified', 'Matching certificates were issued by %s.'];
        $expired = [
            'Verified, but expired',
            'A matching certificate was issued by %s, but its expiry date has passed.',
        ];
        $expiredmany = [
            'Verified, but expired',
            'Matching certificates were issued by %s, but their expiry dates have passed.',
        ];
        $unconfirmed = [
            'Verified, but not confirmed as current',
            'A matching certificate was issued by %s, but its expiry date is not available, so this page cannot confirm '
                . 'that it is still current.',
        ];
        $unconfirmedmany = [
            'Verified, but not confirmed as current',
            'Matching certificates were issued by %s, but their expiry dates are not available, so this page cannot '
                . 'confirm that they are still current.',
        ];
        $someexpired = [
            'Verified, but some certificates have expired',
            'Matching certificates were issued by %s, but at least one has expired. Check the status of each certificate '
                . 'below.',
        ];
        $someunconfirmed = [
            'Verified, but not all certificates are confirmed as current',
            'Matching certificates were issued by %s, but the expiry date of at least one is not available, so this page '
                . 'cannot confirm that all of them are still current. Check the status of each certificate below.',
        ];

        return [
            'no expiry element' => [['none'], 'verified', ...$verified],
            'not expired' => [['ok'], 'verified', ...$verified],
            'expires soon' => [['expire-soon'], 'verified', ...$verified],
            'two current certificates' => [['none', 'ok'], 'verified', ...$verifiedmany],
            'current certificates' => [['none', 'ok', 'expire-soon'], 'verified', ...$verifiedmany],
            'expired' => [['expired'], 'verifiedexpired', ...$expired],
            'all expired' => [['expired', 'expired'], 'verifiedexpired', ...$expiredmany],
            'unavailable' => [['unavailable'], 'verifiedunconfirmed', ...$unconfirmed],
            'all unavailable' => [['unavailable', 'unavailable'], 'verifiedunconfirmed', ...$unconfirmedmany],
            'expired and current' => [['ok', 'expired'], 'verifiedsomeexpired', ...$someexpired],
            'expired and no expiry element' => [['none', 'expired'], 'verifiedsomeexpired', ...$someexpired],
            'expired and unavailable' => [['expired', 'unavailable'], 'verifiedsomeexpired', ...$someexpired],
            'every state' => [
                ['none', 'ok', 'expire-soon', 'expired', 'unavailable'],
                'verifiedsomeexpired',
                ...$someexpired,
            ],
            'unavailable and current' => [['ok', 'unavailable'], 'verifiedsomeunconfirmed', ...$someunconfirmed],
            'unavailable and no expiry element' => [
                ['none', 'unavailable'],
                'verifiedsomeunconfirmed',
                ...$someunconfirmed,
            ],
            'unavailable and expires soon' => [
                ['expire-soon', 'unavailable'],
                'verifiedsomeunconfirmed',
                ...$someunconfirmed,
            ],
        ];
    }

    /**
     * The outcome is only green when no match has expired or is unconfirmed, and every card keeps its own status.
     *
     * @param string[] $states
     * @param string $outcome The language string of the outcome heading.
     * @param string $heading The expected outcome heading.
     * @param string $description The expected outcome description, with the site name as %s. It is worded for one match,
     *      or for several.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('outcome_provider')]
    public function test_outcome_of_matching_certificates(
        array $states,
        string $outcome,
        string $heading,
        string $description
    ): void {
        $issues = array_map(fn(string $state): stdClass => $this->create_issue_with_state($state), $states);

        $html = $this->render_results($issues);

        $current = $outcome === 'verified';
        $this->assertSame($heading, get_string($outcome, 'customcert'));
        $this->assertStringContainsString('>' . $heading . '<', $html);
        $sitename = get_site()->fullname;
        $this->assertStringContainsString(s(sprintf($description, $sitename)), $html);
        $this->assertSame($current, str_contains($html, 'alert-success'));
        $this->assertSame(!$current, str_contains($html, 'alert-warning'));
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
        $this->assertSame(count($states), substr_count($html, 'mod_customcert-verify-card card'));

        $badges = [
            'ok' => 'expirystatusvalid',
            'expire-soon' => 'expirystatussoon',
            'expired' => 'expirystatusexpired',
            'unavailable' => 'expirystatusunavailable',
        ];
        foreach ($badges as $state => $stringname) {
            $this->assertSame(
                count(array_keys($states, $state, true)),
                substr_count($html, '>' . get_string($stringname, 'customcert') . '<'),
                $state
            );
        }
    }

    /**
     * A verified result shows the outcome before the card, with the credential details.
     */
    public function test_verified_result(): void {
        $issue = $this->create_issue();
        $html = $this->render_results([$issue]);

        $this->assertStringContainsString('alert-success', $html);
        $this->assertStringContainsString(get_string('verifieddescone', 'customcert', get_site()->fullname), $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
        $this->assertLessThan(strpos($html, 'Hello world certificate'), strpos($html, get_string('verified', 'customcert')));
        $this->assertStringContainsString('Hello world certificate', $html);
        $this->assertStringContainsString('Mark Smith', $html);
        $this->assertStringContainsString('Computing 101', $html);
        $this->assertStringContainsString('ABCD1234EF', $html);
        $this->assertStringContainsString(userdate((int)$issue->timecreated, get_string('strftimedate', 'langconfig')), $html);
    }

    /**
     * Each card shows the code stored for its issue, whatever the case of the code that was entered.
     */
    public function test_cards_show_the_stored_codes(): void {
        $html = $this->render_results([
            $this->create_issue(null, null, 'ABCD1234EF'),
            $this->create_issue(null, null, 'abcd1234ef'),
        ]);

        $this->assertSame(2, substr_count($html, 'mod_customcert-verify-card card'));
        $this->assertStringContainsString('>ABCD1234EF<', $html);
        $this->assertStringContainsString('>abcd1234ef<', $html);
    }

    /**
     * A stored code of 0 is shown on the card, and an empty stored code is not.
     */
    public function test_card_shows_a_zero_code_only(): void {
        $html = $this->render_results([$this->create_issue(null, null, '0')]);
        $this->assertStringContainsString('<bdi dir="ltr">0</bdi>', $html);
        $this->assertStringContainsString(get_string('verificationcode', 'customcert'), $html);

        $html = $this->render_results([$this->create_issue(null, null, '')]);
        $this->assertStringNotContainsString('mod_customcert-verify-code', $html);
        $this->assertStringNotContainsString(get_string('verificationcode', 'customcert'), $html);
    }

    /**
     * A code with hyphens is kept by the form and shown on the card as stored.
     */
    public function test_hyphenated_code(): void {
        $this->resetAfterTest();

        verify_certificate_form::mock_submit(['code' => '0123-4567-8901']);
        $form = new verify_certificate_form(new \moodle_url('/mod/customcert/verify_certificate.php'));
        $this->assertNotNull($form->get_data());
        ob_start();
        $form->display();
        $formhtml = ob_get_clean();
        $this->assertStringContainsString('value="0123-4567-8901"', $formhtml);

        $html = $this->render_results([$this->create_issue(null, null, '0123-4567-8901')]);
        $this->assertStringContainsString('>0123-4567-8901<', $html);
    }

    /**
     * The site name is escaped once in the outcome, whether or not names have their HTML tags stripped.
     */
    public function test_site_name_is_escaped_once(): void {
        global $CFG, $SITE;

        $issue = $this->create_issue();

        foreach ([0, 1] as $striptags) {
            $CFG->formatstringstriptags = $striptags;
            foreach (['Research & Training', 'Research &amp; Training'] as $fullname) {
                $SITE->fullname = $fullname;

                $html = $this->render_results([$issue]);

                $this->assertStringContainsString('issued by Research &amp; Training.', $html);
                $this->assertStringNotContainsString('&amp;amp;', $html);
            }
        }
    }

    /**
     * The result accepts the previous input: no code, and a supplied expiry.
     */
    public function test_result_without_code_and_with_supplied_expiry(): void {
        global $PAGE;

        $issue = $this->create_issue();
        unset($issue->code);
        $issue->expiry = '<span class="customcertelement-expiry ok">1 January 2030</span>';

        $exported = (new verify_certificate_result($issue))->export_for_template($PAGE->get_renderer('mod_customcert'));
        $html = $this->render_results([$issue]);

        $this->assertDebuggingNotCalled();
        $this->assertSame($issue->expiry, $exported->expiry);
        $this->assertSame('', $exported->code);
        $this->assertFalse($exported->hasexpirystatus);
        $this->assertStringNotContainsString('<dt>' . get_string('verificationcode', 'customcert') . '</dt>', $html);
    }

    /**
     * Each matching issue is shown in its own card.
     */
    public function test_multiple_issues_are_shown_separately(): void {
        $html = $this->render_results([$this->create_issue(), $this->create_issue()]);

        $this->assertSame(2, substr_count($html, 'mod_customcert-verify-card card'));
        $this->assertSame(1, substr_count($html, 'mod_customcert-verify-outcome alert'));
    }

    /**
     * A code that is not found shows guidance and no certificate details.
     */
    public function test_not_verified_result(): void {
        $html = $this->render_results([]);

        $this->assertStringContainsString('alert-danger', $html);
        $this->assertStringContainsString(get_string('notverified', 'customcert'), $html);
        $this->assertStringContainsString(get_string('notverifieddesc', 'customcert'), $html);
        $this->assertStringContainsString(get_string('notverifiedguidance', 'customcert'), $html);
        $this->assertStringNotContainsString('mod_customcert-verify-card', $html);
        $this->assertStringNotContainsString(get_string('verifieddescone', 'customcert', get_site()->fullname), $html);
        $this->assertStringNotContainsString(get_string('entercodemanually', 'customcert'), $html);
    }

    /**
     * When the form is not shown, a not verified result links back to the form.
     */
    public function test_not_verified_result_links_to_the_form_without_the_form(): void {
        global $PAGE;

        $result = new stdClass();
        $result->success = false;
        $result->issues = [];
        $url = (new \moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => 1]))->out(false);

        $html = $PAGE->get_renderer('mod_customcert')->render(new verify_certificate_results($result, $url));

        $this->assertStringContainsString(get_string('entercodemanually', 'customcert'), $html);
        $this->assertStringContainsString(s($url), $html);
    }

    /**
     * A QR code visit without a usable code shows guidance and a link to the form, not a failed verification.
     */
    public function test_missing_qr_code_shows_guidance(): void {
        global $PAGE;

        $result = new stdClass();
        $result->success = false;
        $result->issues = [];
        $result->nocode = true;
        $url = (new \moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => 5]))->out(false);

        $html = $PAGE->get_renderer('mod_customcert')->render(new verify_certificate_results($result, $url));

        $this->assertStringContainsString(get_string('verifynocode', 'customcert'), $html);
        $this->assertStringContainsString(get_string('verifynocodedesc', 'customcert'), $html);
        $this->assertStringContainsString(get_string('verifynocodeguidance', 'customcert'), $html);
        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString(get_string('entercodemanually', 'customcert'), $html);
        $this->assertStringContainsString('href="' . s($url) . '"', $html);
        $this->assertStringNotContainsString(get_string('notverified', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('notverifieddesc', 'customcert'), $html);
        $this->assertStringNotContainsString('alert-danger', $html);
        $this->assertStringNotContainsString('mod_customcert-verify-card', $html);
    }

    /**
     * Missing, blank and invalid codes are all empty once cleaned, which is when the guidance is shown.
     */
    public function test_unusable_codes_are_empty_once_cleaned(): void {
        foreach (['', ' ', "\t\n", '!!!', '<>'] as $code) {
            $this->assertSame('', clean_param($code, PARAM_ALPHANUMEXT), $code);
        }
        $this->assertSame('ABCD-123_ef', clean_param('ABCD-123_ef', PARAM_ALPHANUMEXT));
    }

    /**
     * The form has a labelled code field, and does not show an error before anything is submitted.
     */
    public function test_form_has_a_labelled_code_field(): void {
        $this->resetAfterTest();

        $form = new verify_certificate_form(new \moodle_url('/mod/customcert/verify_certificate.php'));
        $this->assertNull($form->get_data());
        ob_start();
        $form->display();
        $html = ob_get_clean();

        $this->assertStringContainsString(get_string('verificationcode', 'customcert'), $html);
        $this->assertStringContainsString('name="code"', $html);
        $this->assertStringContainsString(get_string('verify', 'customcert'), $html);
        $this->assertStringNotContainsString(get_string('verificationcodeerror', 'customcert'), $html);
    }

    /**
     * Data provider for submitted codes that are empty, or become empty once cleaned.
     *
     * @return array
     */
    public static function unusable_code_provider(): array {
        return [
            'empty' => [''],
            'spaces' => ['   '],
            'only invalid characters' => ['!!!'],
            'markup' => ['<>'],
        ];
    }

    /**
     * A submitted code that is empty once cleaned is reported on the field.
     *
     * @param string $code
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_code_provider')]
    public function test_form_reports_an_unusable_code(string $code): void {
        $this->resetAfterTest();

        verify_certificate_form::mock_submit(['code' => $code]);
        $form = new verify_certificate_form(new \moodle_url('/mod/customcert/verify_certificate.php'));
        $this->assertTrue($form->is_submitted());
        $this->assertNull($form->get_data());
        ob_start();
        $form->display();
        $html = ob_get_clean();

        $this->assertStringContainsString(get_string('verificationcodeerror', 'customcert'), $html);
    }

    /**
     * A submission without a code field is reported on the field, whether or not the action URL carries a code.
     */
    public function test_form_reports_a_submission_without_a_code_field(): void {
        $this->resetAfterTest();

        foreach (['/mod/customcert/verify_certificate.php', '/mod/customcert/verify_certificate.php?code=ABCD1234EF'] as $url) {
            verify_certificate_form::mock_submit([]);
            $form = new verify_certificate_form(new \moodle_url($url));
            $this->assertTrue($form->is_submitted());
            $this->assertNull($form->get_data());
            ob_start();
            $form->display();
            $html = ob_get_clean();

            $this->assertDebuggingNotCalled();
            $this->assertStringContainsString(get_string('verificationcodeerror', 'customcert'), $html);
        }
    }

    /**
     * A submitted code is cleaned as before, so it does not need to be exactly as stored.
     */
    public function test_form_accepts_a_usable_code(): void {
        $this->resetAfterTest();

        verify_certificate_form::mock_submit(['code' => 'abcd-1234_EF!']);
        $form = new verify_certificate_form(new \moodle_url('/mod/customcert/verify_certificate.php'));
        $data = $form->get_data();

        $this->assertNotNull($data);
        $this->assertSame('abcd-1234_EF', $data->code);
    }

    /**
     * A code of 0 is a usable code.
     */
    public function test_form_accepts_a_zero_code(): void {
        $this->resetAfterTest();

        verify_certificate_form::mock_submit(['code' => '0']);
        $form = new verify_certificate_form(new \moodle_url('/mod/customcert/verify_certificate.php'));
        $data = $form->get_data();

        $this->assertNotNull($data);
        $this->assertSame('0', $data->code);
    }

    /**
     * A result without an issue id or expiry, as previously accepted, shows no expiry information.
     */
    public function test_result_without_issue_id_or_expiry(): void {
        global $PAGE;

        $issue = $this->create_issue(['dateitem' => '-8', 'dateformat' => 'strftimedate', 'startfrom' => '-1']);
        unset($issue->id);

        $exported = (new verify_certificate_result($issue))->export_for_template($PAGE->get_renderer('mod_customcert'));

        $this->assertDebuggingNotCalled();
        $this->assertFalse($exported->hasexpirystatus);
        $this->assertFalse($exported->expiryunavailable);
        $this->assertObjectNotHasProperty('expiry', $exported);
    }
}
