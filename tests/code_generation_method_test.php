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
 * Tests for the code generation method chosen for each certificate activity.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use backup;
use context_system;
use mod_customcert\callback\instance_callbacks;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\element_factory;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use restore_controller;
use restore_dbops;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the code generation method chosen for each certificate activity.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(certificate_issue_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(instance_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_code\element::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_customcert_activity_structure_step::class)]
final class code_generation_method_test extends advanced_testcase {
    /** @var string Pattern of a code made by the upper/lower/digits method. */
    private const ALPHANUMERIC = '/^[A-Za-z0-9]{10}$/';

    /** @var string Pattern of a code made by the digits with hyphens method. */
    private const HYPHENS = '/^\d{4}-\d{4}-\d{4}$/';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a certificate activity.
     *
     * @param array $options Module options.
     * @return stdClass The activity record.
     */
    private function create_certificate(array $options = []): stdClass {
        return $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
        ] + $options);
    }

    /**
     * Add Code elements to the first page of a template.
     *
     * @param int $templateid
     * @param int $count Number of Code elements.
     * @return int[] The element ids.
     */
    private function add_code_elements(int $templateid, int $count = 1): array {
        global $DB;

        $pageid = (int)$DB->get_field('customcert_pages', 'id', ['templateid' => $templateid], MUST_EXIST);
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = (int)$DB->insert_record('customcert_elements', (object)[
                'pageid' => $pageid,
                'element' => 'code',
                'name' => 'Code ' . $i,
                'data' => json_encode(['font' => 'helvetica', 'fontsize' => 12, 'colour' => '#000000', 'width' => 0]),
                'posx' => 10,
                'posy' => 20 * $i,
                'refpoint' => 0,
                'alignment' => 'L',
                'sequence' => $i,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        return $ids;
    }

    /**
     * Issue a certificate to a new user through the issuing service.
     *
     * @param stdClass $customcert The activity record.
     * @return array{0: stdClass, 1: stdClass} The user and the issue.
     */
    private function issue_to_new_user(stdClass $customcert): array {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course, 'student');
        $issueid = certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$user->id);

        return [$user, $DB->get_record('customcert_issues', ['id' => $issueid], '*', MUST_EXIST)];
    }

    /**
     * Get the code generation method stored on an activity.
     *
     * @param int $customcertid
     * @return int
     */
    private function get_method(int $customcertid): int {
        global $DB;

        return (int)$DB->get_field('customcert', 'codegenerationmethod', ['id' => $customcertid], MUST_EXIST);
    }

    /**
     * Get the text drawn on the pages of a PDF.
     *
     * @param string $pdf
     * @return string
     */
    private function get_pdf_text(string $pdf): string {
        preg_match_all('/stream\r?\n(.*?)\nendstream/s', $pdf, $matches);

        $text = '';
        foreach ($matches[1] as $stream) {
            $content = @gzuncompress($stream);
            $text .= $content === false ? $stream : $content;
        }

        return $text;
    }

    /**
     * Data provider of site settings and the method a new activity starts with.
     *
     * @return array
     */
    public static function site_default_provider(): array {
        return [
            'alphanumeric' => ['0', 0],
            'hyphens' => ['1', 1],
            'invalid' => ['7', 0],
            'leading zero' => ['01', 0],
            'decimal' => ['1.5', 0],
            'trailing text' => ['1junk', 0],
            'padded' => [' 1', 0],
            'missing' => [null, 0],
        ];
    }

    /**
     * A new activity starts with the site default, and the default is the alphanumeric method when it is invalid.
     *
     * @param string|null $setting
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('site_default_provider')]
    public function test_new_activity_starts_with_site_default(?string $setting, int $expected): void {
        if ($setting === null) {
            unset_config('codegenerationmethod', 'customcert');
        } else {
            set_config('codegenerationmethod', $setting, 'customcert');
        }

        $this->assertSame($expected, certificate_issue_service::get_default_code_generation_method());
        $this->assertSame($expected, $this->get_method((int)$this->create_certificate()->id));
    }

    /**
     * The method chosen for an activity is kept, whatever the site default is.
     */
    public function test_new_activity_keeps_the_chosen_method(): void {
        set_config('codegenerationmethod', '1', 'customcert');

        $this->assertSame(0, $this->get_method((int)$this->create_certificate(['codegenerationmethod' => 0])->id));
    }

    /**
     * Two activities issue codes in their own formats, with no Code element in either template.
     */
    public function test_activities_issue_codes_using_their_own_method(): void {
        global $DB;

        set_config('codegenerationmethod', '0', 'customcert');
        $hyphens = $this->create_certificate(['codegenerationmethod' => 1]);
        $alphanumeric = $this->create_certificate(['codegenerationmethod' => 0]);
        // The site default is the opposite of the first activity, and unrelated to the second.
        set_config('codegenerationmethod', '1', 'customcert');

        $this->assertSame(0, $DB->count_records('customcert_elements'));
        for ($i = 0; $i < 3; $i++) {
            [, $issue] = $this->issue_to_new_user($hyphens);
            $this->assertMatchesRegularExpression(self::HYPHENS, $issue->code);
            [, $issue] = $this->issue_to_new_user($alphanumeric);
            $this->assertMatchesRegularExpression(self::ALPHANUMERIC, $issue->code);
        }
    }

    /**
     * Changing the site default does not change an existing activity.
     */
    public function test_site_default_change_does_not_change_existing_activity(): void {
        set_config('codegenerationmethod', '1', 'customcert');
        $customcert = $this->create_certificate();
        $this->assertSame(1, $this->get_method((int)$customcert->id));

        set_config('codegenerationmethod', '0', 'customcert');

        $this->assertSame(1, $this->get_method((int)$customcert->id));
        [, $issue] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::HYPHENS, $issue->code);

        $newcertificate = $this->create_certificate();
        $this->assertSame(0, $this->get_method((int)$newcertificate->id));
    }

    /**
     * Changing the method of an activity leaves the codes already issued alone, and they can still be found.
     */
    public function test_changing_method_keeps_issued_codes(): void {
        global $DB;

        $customcert = $this->create_certificate(['codegenerationmethod' => 0]);
        [$firstuser, $first] = $this->issue_to_new_user($customcert);

        instance_callbacks::update_instance((object)[
            'instance' => $customcert->id,
            'codegenerationmethod' => 1,
        ], null);
        $this->assertSame(1, $this->get_method((int)$customcert->id));

        $this->assertSame($first->code, $DB->get_field('customcert_issues', 'code', ['id' => $first->id]));
        $this->assertSame(
            (int)$first->id,
            (int)$DB->get_field('customcert_issues', 'id', ['code' => $first->code, 'customcertid' => $customcert->id])
        );
        $this->assert_code_still_verifies($customcert, $first);
        // Issuing again to the same user returns the existing issue.
        $this->assertSame(
            (int)$first->id,
            certificate_issue_service::create()->issue_certificate((int)$customcert->id, (int)$firstuser->id)
        );

        [, $second] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::HYPHENS, $second->code);
    }

    /**
     * Assert that a code still resolves to the issue and user it was issued to, as in the lookup of the
     * verification page, which cannot be included here as it may exit.
     *
     * @param stdClass $customcert The activity record.
     * @param stdClass $issue The issue.
     */
    private function assert_code_still_verifies(stdClass $customcert, stdClass $issue): void {
        global $DB;

        $sql = "SELECT ci.id, ci.userid
                  FROM {customcert} c
                  JOIN {customcert_issues} ci ON c.id = ci.customcertid
                  JOIN {user} u ON ci.userid = u.id
                 WHERE ci.code = :code AND c.id = :customcertid";
        $found = $DB->get_records_sql($sql, ['code' => $issue->code, 'customcertid' => $customcert->id]);

        $this->assertCount(1, $found);
        $this->assertSame((int)$issue->id, (int)reset($found)->id);
        $this->assertSame((int)$issue->userid, (int)reset($found)->userid);
    }

    /**
     * Updating an activity without the field leaves its method alone.
     */
    public function test_update_without_the_field_keeps_the_method(): void {
        $customcert = $this->create_certificate(['codegenerationmethod' => 1]);

        instance_callbacks::update_instance((object)['instance' => $customcert->id, 'name' => 'Renamed'], null);

        $this->assertSame(1, $this->get_method((int)$customcert->id));
    }

    /**
     * Without an activity, or for an unknown one, codes use the site default.
     */
    public function test_generate_code_without_activity_context_uses_site_default(): void {
        $service = certificate_issue_service::create();
        $customcert = $this->create_certificate(['codegenerationmethod' => 0]);

        set_config('codegenerationmethod', '1', 'customcert');
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code());
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code(null));
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code(99999));
        $this->assertMatchesRegularExpression(self::ALPHANUMERIC, $service->generate_code((int)$customcert->id));

        foreach (['01', '1.5', '1junk'] as $malformed) {
            set_config('codegenerationmethod', $malformed, 'customcert');
            $this->assertMatchesRegularExpression(self::ALPHANUMERIC, $service->generate_code());
        }
    }

    /**
     * The actual certificate shows the stored code on every Code element, and previews do not issue anything.
     */
    public function test_multiple_code_elements_show_the_stored_code(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerationmethod' => 1]);
        $this->add_code_elements((int)$customcert->templateid, 2);
        [$user, $issue] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::HYPHENS, $issue->code);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();

        $pdf = $service->generate_pdf($template, false, (int)$user->id, true);
        $this->assertSame(2, substr_count($this->get_pdf_text($pdf), $issue->code));

        $issuecount = $DB->count_records('customcert_issues');
        $preview = $this->get_pdf_text($service->generate_pdf($template, true, (int)$user->id, true));
        // Only drawn text counts: the PDF metadata holds random UUIDs that can look like a code.
        $this->assertSame(2, preg_match_all('/\[\(\d{4}-\d{4}-\d{4}\)\] TJ/', $preview));
        $this->assertStringNotContainsString($issue->code, $preview);
        $this->assertSame($issuecount, $DB->count_records('customcert_issues'));
    }

    /**
     * An activity's Code element previews with the activity's method.
     */
    public function test_activity_code_element_previews_use_the_activity_method(): void {
        global $DB;

        set_config('codegenerationmethod', '0', 'customcert');
        $hyphens = $this->create_certificate(['codegenerationmethod' => 1]);
        set_config('codegenerationmethod', '1', 'customcert');
        $alphanumeric = $this->create_certificate(['codegenerationmethod' => 0]);

        $factory = element_factory::build_with_defaults();
        foreach ([[$hyphens, '/\d{4}-\d{4}-\d{4}/'], [$alphanumeric, '/>[A-Za-z0-9]{10}</']] as [$customcert, $pattern]) {
            [$elementid] = $this->add_code_elements((int)$customcert->templateid);
            $element = $factory->create_from_record($DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST));
            $this->assertMatchesRegularExpression($pattern, $element->render_html());
        }

        $this->assertSame(0, $DB->count_records('customcert_issues'));
    }

    /**
     * A Code element of a standalone site template previews with the site default.
     */
    public function test_site_template_code_element_preview_uses_site_default(): void {
        global $DB;

        $template = template::create('Site template', context_system::instance()->id);
        template_service::create()->add_page($template, false);
        [$elementid] = $this->add_code_elements($template->get_id());
        $element = element_factory::build_with_defaults()
            ->create_from_record($DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST));

        set_config('codegenerationmethod', '1', 'customcert');
        $this->assertMatchesRegularExpression('/\d{4}-\d{4}-\d{4}/', $element->render_html());

        set_config('codegenerationmethod', '0', 'customcert');
        $this->assertMatchesRegularExpression('/>[A-Za-z0-9]{10}</', $element->render_html());

        $this->assertSame(0, $DB->count_records('customcert_issues'));
    }

    /**
     * Back up a course and restore it into a new one, optionally changing the activity XML first.
     *
     * @param stdClass $course
     * @param string $shortname Short name of the new course.
     * @param callable|null $edit Receives the activity XML and returns the XML to restore.
     * @return stdClass The restored activity record.
     */
    private function backup_and_restore(stdClass $course, string $shortname, ?callable $edit = null): stdClass {
        global $CFG, $DB, $USER;

        $backupid = 'cc-method-' . $shortname;
        $bc = new \backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(1);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $backuppath = $CFG->tempdir . '/backup/' . $backupid;
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $backuppath);
        $bc->destroy();

        if ($edit) {
            $activityxmls = glob($backuppath . '/activities/customcert_*/customcert.xml');
            $this->assertCount(1, $activityxmls);
            file_put_contents($activityxmls[0], $edit(file_get_contents($activityxmls[0])));
        }

        $categoryid = (int)$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
        $newcourseid = restore_dbops::create_new_course($shortname, $shortname, $categoryid);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        return $DB->get_record('customcert', ['course' => $newcourseid], '*', MUST_EXIST);
    }

    /**
     * The method and the issued codes survive a backup and restore, whatever the site default is.
     */
    public function test_backup_restore_preserves_method_and_codes(): void {
        global $DB;

        $this->setAdminUser();
        set_config('codegenerationmethod', '0', 'customcert');
        $customcert = $this->create_certificate(['codegenerationmethod' => 1]);
        [, $issue] = $this->issue_to_new_user($customcert);

        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $restored = $this->backup_and_restore($course, 'ccmethod1');

        $this->assertSame(1, (int)$restored->codegenerationmethod);
        $this->assertSame($issue->code, $DB->get_field('customcert_issues', 'code', ['customcertid' => $restored->id]));
    }

    /**
     * A backup without the field restores with the destination site's default.
     */
    public function test_restore_of_legacy_backup_uses_destination_site_default(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerationmethod' => 0]);
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $strip = function (string $xml): string {
            $stripped = preg_replace('#<codegenerationmethod>.*?</codegenerationmethod>#s', '', $xml, 1, $count);
            $this->assertSame(1, $count);

            return $stripped;
        };

        set_config('codegenerationmethod', '1', 'customcert');
        $this->assertSame(1, (int)$this->backup_and_restore($course, 'ccmethod2', $strip)->codegenerationmethod);

        set_config('codegenerationmethod', '0', 'customcert');
        $this->assertSame(0, (int)$this->backup_and_restore($course, 'ccmethod3', $strip)->codegenerationmethod);

        set_config('codegenerationmethod', '01', 'customcert');
        $this->assertSame(0, (int)$this->backup_and_restore($course, 'ccmethod4', $strip)->codegenerationmethod);
    }

    /**
     * A duplicated activity keeps the method of the original, not the site default.
     */
    public function test_duplicate_keeps_the_method(): void {
        $this->setAdminUser();
        set_config('codegenerationmethod', '0', 'customcert');
        $customcert = $this->create_certificate(['codegenerationmethod' => 1]);

        $newcm = \core_courseformat\formatactions::cm((int)$customcert->course)->duplicate((int)$customcert->cmid);

        $this->assertSame(1, $this->get_method((int)$newcm->instance));
    }
}
