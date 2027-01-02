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
 * Tests for the code generator chosen for each certificate activity.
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
use mod_customcert\service\code_generator_registry;
use mod_customcert\service\element_factory;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use customcertcode_testgen\generator as testgen;
use restore_controller;
use restore_dbops;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/customcertcode_testgen/generator.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the code generator chosen for each certificate activity.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(certificate_issue_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(instance_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\customcertelement_code\element::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_customcert_activity_structure_step::class)]
final class code_generator_selection_test extends advanced_testcase {
    /** @var string Pattern of a code made by the upper/lower/digits method. */
    private const ALPHANUMERIC = '/^[A-Za-z0-9]{10}$/';

    /** @var string Pattern of a code made by the prefix and suffix generator with its settings below. */
    private const PREFIXSUFFIX = '/^CERT-[A-Za-z0-9]{8}-2027$/';

    /** @var array The settings of a prefix and suffix generator that make codes matching PREFIXSUFFIX. */
    private const PREFIXSUFFIX_FIELDS = [
        'customcertcode_prefixsuffix_prefix' => 'CERT-',
        'customcertcode_prefixsuffix_suffix' => '-2027',
        'customcertcode_prefixsuffix_length' => '8',
    ];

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
     * Get the code generator stored on an activity.
     *
     * @param int $customcertid
     * @return string
     */
    private function get_generator(int $customcertid): string {
        global $DB;

        return $DB->get_field('customcert', 'codegenerator', ['id' => $customcertid], MUST_EXIST);
    }

    /**
     * Get the settings of the code generator stored on an activity.
     *
     * @param int $customcertid
     * @return string|null
     */
    private function get_config_json(int $customcertid): ?string {
        global $DB;

        return $DB->get_field('customcert', 'codegeneratorconfig', ['id' => $customcertid], MUST_EXIST);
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
     * Data provider of site settings and the generator a new activity starts with.
     *
     * @return array
     */
    public static function site_default_provider(): array {
        return [
            'alphanumeric' => ['alphanumeric', 'alphanumeric'],
            'hyphens' => ['digitshyphens', 'digitshyphens'],
            'prefix and suffix' => ['prefixsuffix', 'prefixsuffix'],
            'not installed' => ['uninstalled', 'alphanumeric'],
            'legacy number' => ['1', 'alphanumeric'],
            'padded' => [' digitshyphens', 'alphanumeric'],
            'missing' => [null, 'alphanumeric'],
        ];
    }

    /**
     * A new activity starts with the site default, and the default is the alphanumeric generator when it is invalid.
     *
     * @param string|null $setting
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('site_default_provider')]
    public function test_new_activity_starts_with_site_default(?string $setting, string $expected): void {
        if ($setting === null) {
            unset_config('codegenerator', 'customcert');
        } else {
            set_config('codegenerator', $setting, 'customcert');
        }

        $customcertid = (int)$this->create_certificate()->id;

        $this->assertSame($expected, $this->get_generator($customcertid));
        // The settings start as those of the site, or none for a generator without settings.
        $this->assertSame(
            $expected === 'prefixsuffix' ? '{"prefix":"","suffix":"","length":10}' : null,
            $this->get_config_json($customcertid)
        );
    }

    /**
     * The generator chosen for an activity is kept, whatever the site default is.
     */
    public function test_new_activity_keeps_the_chosen_generator(): void {
        set_config('codegenerator', 'digitshyphens', 'customcert');

        $customcert = $this->create_certificate(['codegenerator' => 'alphanumeric']);
        $this->assertSame('alphanumeric', $this->get_generator((int)$customcert->id));
    }

    /**
     * Two activities issue codes in their own formats, with no Code element in either template.
     */
    public function test_activities_issue_codes_using_their_own_generator(): void {
        global $DB;

        set_config('codegenerator', 'alphanumeric', 'customcert');
        $hyphens = $this->create_certificate(['codegenerator' => 'digitshyphens']);
        $alphanumeric = $this->create_certificate(['codegenerator' => 'alphanumeric']);
        // The site default is the opposite of the first activity, and unrelated to the second.
        set_config('codegenerator', 'digitshyphens', 'customcert');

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
        set_config('codegenerator', 'digitshyphens', 'customcert');
        $customcert = $this->create_certificate();
        $this->assertSame('digitshyphens', $this->get_generator((int)$customcert->id));

        set_config('codegenerator', 'alphanumeric', 'customcert');

        $this->assertSame('digitshyphens', $this->get_generator((int)$customcert->id));
        [, $issue] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::HYPHENS, $issue->code);

        $newcertificate = $this->create_certificate();
        $this->assertSame('alphanumeric', $this->get_generator((int)$newcertificate->id));
    }

    /**
     * Changing the generator of an activity leaves the codes already issued alone, and they can still be found.
     */
    public function test_changing_generator_keeps_issued_codes(): void {
        global $DB;

        $customcert = $this->create_certificate(['codegenerator' => 'alphanumeric']);
        [$firstuser, $first] = $this->issue_to_new_user($customcert);

        instance_callbacks::update_instance((object)[
            'instance' => $customcert->id,
            'codegenerator' => 'digitshyphens',
        ], null);
        $this->assertSame('digitshyphens', $this->get_generator((int)$customcert->id));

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
     * Updating an activity without the field leaves its generator alone.
     */
    public function test_update_without_the_field_keeps_the_generator(): void {
        $customcert = $this->create_certificate(['codegenerator' => 'digitshyphens']);

        instance_callbacks::update_instance((object)['instance' => $customcert->id, 'name' => 'Renamed'], null);

        $this->assertSame('digitshyphens', $this->get_generator((int)$customcert->id));
    }

    /**
     * Without an activity, or for an unknown one, codes use the site default.
     */
    public function test_generate_code_without_activity_context_uses_site_default(): void {
        $service = certificate_issue_service::create();
        $customcert = $this->create_certificate(['codegenerator' => 'alphanumeric']);

        set_config('codegenerator', 'digitshyphens', 'customcert');
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code());
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code(null));
        $this->assertMatchesRegularExpression(self::HYPHENS, $service->generate_code(99999));
        $this->assertMatchesRegularExpression(self::ALPHANUMERIC, $service->generate_code((int)$customcert->id));

        foreach (['01', '1.5', 'uninstalled'] as $malformed) {
            set_config('codegenerator', $malformed, 'customcert');
            $this->assertMatchesRegularExpression(self::ALPHANUMERIC, $service->generate_code());
        }
    }

    /**
     * The actual certificate shows the stored code on every Code element, and previews do not issue anything.
     */
    public function test_multiple_code_elements_show_the_stored_code(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'digitshyphens']);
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
     * An activity's Code element previews with the activity's generator.
     */
    public function test_activity_code_element_previews_use_the_activity_generator(): void {
        global $DB;

        set_config('codegenerator', 'alphanumeric', 'customcert');
        $hyphens = $this->create_certificate(['codegenerator' => 'digitshyphens']);
        set_config('codegenerator', 'digitshyphens', 'customcert');
        $alphanumeric = $this->create_certificate(['codegenerator' => 'alphanumeric']);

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

        set_config('codegenerator', 'digitshyphens', 'customcert');
        $this->assertMatchesRegularExpression('/\d{4}-\d{4}-\d{4}/', $element->render_html());

        set_config('codegenerator', 'alphanumeric', 'customcert');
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

        $backupid = 'cc-generator-' . $shortname;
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
     * The generator, its settings and the issued codes survive a backup and restore, whatever the site default is.
     */
    public function test_backup_restore_preserves_generator_settings_and_codes(): void {
        global $DB;

        $this->setAdminUser();
        set_config('codegenerator', 'alphanumeric', 'customcert');
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        [, $issue] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::PREFIXSUFFIX, $issue->code);
        // The site settings of the generator are not what was chosen for the activity.
        set_config('prefix', 'OTHER', 'customcertcode_prefixsuffix');

        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $restored = $this->backup_and_restore($course, 'ccgen1');

        $this->assertSame('prefixsuffix', $restored->codegenerator);
        $this->assertSame('{"prefix":"CERT-","suffix":"-2027","length":8}', $restored->codegeneratorconfig);
        $this->assertSame($issue->code, $DB->get_field('customcert_issues', 'code', ['customcertid' => $restored->id]));
        [, $next] = $this->issue_to_new_user($restored);
        $this->assertMatchesRegularExpression(self::PREFIXSUFFIX, $next->code);
    }

    /**
     * An explicitly backed up null settings is restored as null, and is not replaced by the site settings.
     */
    public function test_restore_keeps_explicit_null_settings(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix']);
        $DB->set_field('customcert', 'codegeneratorconfig', null, ['id' => $customcert->id]);
        set_config('prefix', 'SITE', 'customcertcode_prefixsuffix');
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);

        $restored = $this->backup_and_restore($course, 'ccgen2');

        $this->assertSame('prefixsuffix', $restored->codegenerator);
        $this->assertNull($restored->codegeneratorconfig);
    }

    /**
     * A backup from before generators were plugins restores its method as the matching generator, and one from
     * before the method was chosen per activity uses the destination's site default.
     */
    public function test_restore_of_legacy_backups(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'alphanumeric']);
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $legacy = function (?int $method): callable {
            return function (string $xml) use ($method): string {
                $pattern = '#<codegenerator>.*?</codegenerator>\s*<codegeneratorconfig>.*?</codegeneratorconfig>#s';
                $xml = preg_replace($pattern, '', $xml, 1, $count);
                $this->assertSame(1, $count);
                $legacy = "<codegenerationmethod>{$method}</codegenerationmethod><keeplocalcopy>";

                return $method === null ? $xml : str_replace('<keeplocalcopy>', $legacy, $xml);
            };
        };

        set_config('codegenerator', 'prefixsuffix', 'customcert');
        $restored = $this->backup_and_restore($course, 'ccgen3', $legacy(1));
        $this->assertSame('digitshyphens', $restored->codegenerator);
        $this->assertNull($restored->codegeneratorconfig);
        $this->assertSame('alphanumeric', $this->backup_and_restore($course, 'ccgen4', $legacy(0))->codegenerator);

        $restored = $this->backup_and_restore($course, 'ccgen5', $legacy(null));
        $this->assertSame('prefixsuffix', $restored->codegenerator);
        // Its settings are stored, so that changing the site settings later does not change it.
        $this->assertSame('{"prefix":"","suffix":"","length":10}', $restored->codegeneratorconfig);
        set_config('codegenerator', 'digitshyphens', 'customcert');
        $this->assertSame('digitshyphens', $this->backup_and_restore($course, 'ccgen6', $legacy(null))->codegenerator);
        set_config('codegenerator', 'uninstalled', 'customcert');
        $this->assertSame('alphanumeric', $this->backup_and_restore($course, 'ccgen7', $legacy(null))->codegenerator);
    }

    /**
     * A generator that is not installed on the destination is replaced by the site default, and the restored
     * activity can issue certificates.
     */
    public function test_restore_with_unavailable_generator_uses_the_site_default(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        [, $issue] = $this->issue_to_new_user($customcert);
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $gone = static fn(string $xml): string => str_replace('<codegenerator>prefixsuffix<', '<codegenerator>thirdparty<', $xml);

        set_config('codegenerator', 'digitshyphens', 'customcert');
        $restored = $this->backup_and_restore($course, 'ccgen8', $gone);

        $this->assertSame('digitshyphens', $restored->codegenerator);
        $this->assertNull($restored->codegeneratorconfig);
        $this->assertSame($issue->code, $DB->get_field('customcert_issues', 'code', ['customcertid' => $restored->id]));
        [, $next] = $this->issue_to_new_user($restored);
        $this->assertMatchesRegularExpression(self::HYPHENS, $next->code);
    }

    /**
     * When the generator that replaces an unavailable one has settings, its defaults at the time are stored with
     * the restored activity, and a later change of the site settings does not change it.
     */
    public function test_restore_with_unavailable_generator_stores_the_default_settings_of_the_replacement(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        $gone = static fn(string $xml): string => str_replace('<codegenerator>prefixsuffix<', '<codegenerator>thirdparty<', $xml);
        set_config('codegenerator', 'prefixsuffix', 'customcert');
        set_config('prefix', 'SITE-', 'customcertcode_prefixsuffix');

        $restored = $this->backup_and_restore($course, 'ccgen9', $gone);
        set_config('prefix', 'CHANGED-', 'customcertcode_prefixsuffix');

        $this->assertSame('prefixsuffix', $restored->codegenerator);
        $this->assertSame('{"prefix":"SITE-","suffix":"","length":10}', $restored->codegeneratorconfig);
        [, $next] = $this->issue_to_new_user($restored);
        $this->assertStringStartsWith('SITE-', $next->code);
        $this->assertNotEmpty($DB->get_records_select('backup_logs', 'message LIKE ?', ['%not installed on this site%']));
    }

    /**
     * Backed up settings that cannot be used are replaced by the defaults of the generator and the restore warns,
     * rather than leaving the activity without settings.
     */
    public function test_restore_with_invalid_settings_uses_the_defaults_and_warns(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        $course = $DB->get_record('course', ['id' => $customcert->course], '*', MUST_EXIST);
        set_config('prefix', 'SITE-', 'customcertcode_prefixsuffix');

        // An empty string and a list are not settings, as only null is no settings.
        foreach (['{"prefix":"a b"}', '', '[]'] as $i => $config) {
            $broken = static fn(string $xml): string => preg_replace(
                '#<codegeneratorconfig>.*?</codegeneratorconfig>#s',
                '<codegeneratorconfig>' . $config . '</codegeneratorconfig>',
                $xml
            );
            $logs = $DB->count_records_select('backup_logs', 'message LIKE ?', ['%settings of the code generator%']);

            $restored = $this->backup_and_restore($course, 'ccgen10' . $i, $broken);

            $this->assertSame('prefixsuffix', $restored->codegenerator, $config);
            $this->assertSame('{"prefix":"SITE-","suffix":"","length":10}', $restored->codegeneratorconfig, $config);
            $this->assertGreaterThan(
                $logs,
                $DB->count_records_select('backup_logs', 'message LIKE ?', ['%settings of the code generator%']),
                $config
            );
        }
    }

    /**
     * A duplicated activity keeps the generator and settings of the original, not the site default.
     */
    public function test_duplicate_keeps_the_generator_and_settings(): void {
        $this->setAdminUser();
        set_config('codegenerator', 'alphanumeric', 'customcert');
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);

        $newcm = \core_courseformat\formatactions::cm((int)$customcert->course)->duplicate((int)$customcert->cmid);

        $this->assertSame('prefixsuffix', $this->get_generator((int)$newcm->instance));
        $this->assertSame($this->get_config_json((int)$customcert->id), $this->get_config_json((int)$newcm->instance));
    }

    /**
     * Settings given when an activity is added are stored, and the site settings are used for those that are not.
     */
    public function test_settings_are_stored_when_an_activity_is_added(): void {
        set_config('prefix', 'SITE', 'customcertcode_prefixsuffix');
        set_config('length', '12', 'customcertcode_prefixsuffix');

        $own = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        $this->assertSame('{"prefix":"CERT-","suffix":"-2027","length":8}', $this->get_config_json((int)$own->id));

        $defaults = $this->create_certificate(['codegenerator' => 'prefixsuffix']);
        $this->assertSame('{"prefix":"SITE","suffix":"","length":12}', $this->get_config_json((int)$defaults->id));

        // Changing the site settings later does not change the activity.
        set_config('prefix', 'CHANGED', 'customcertcode_prefixsuffix');
        $this->assertSame('{"prefix":"SITE","suffix":"","length":12}', $this->get_config_json((int)$defaults->id));
        [, $issue] = $this->issue_to_new_user($defaults);
        $this->assertMatchesRegularExpression('/^SITE[A-Za-z0-9]{12}$/', $issue->code);

        // Settings that are not valid are not stored, even when the form is bypassed.
        $crafted = $this->create_certificate([
            'codegenerator' => 'prefixsuffix',
            'customcertcode_prefixsuffix_prefix' => '<script>',
            'customcertcode_prefixsuffix_length' => '999',
        ]);
        $this->assertSame('{"prefix":"CHANGED","suffix":"","length":12}', $this->get_config_json((int)$crafted->id));

        // A generator that is not installed is not stored for a new activity.
        $unavailable = $this->create_certificate(['codegenerator' => 'uninstalled']);
        $this->assertSame('alphanumeric', $this->get_generator((int)$unavailable->id));
    }

    /**
     * Updating settings, changing the generator and leaving the settings alone.
     */
    public function test_settings_are_stored_when_an_activity_is_updated(): void {
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        $id = (int)$customcert->id;

        // Submitting the same generator without settings keeps them.
        instance_callbacks::update_instance((object)['instance' => $id, 'codegenerator' => 'prefixsuffix'], null);
        $this->assertSame('{"prefix":"CERT-","suffix":"-2027","length":8}', $this->get_config_json($id));

        instance_callbacks::update_instance((object)[
            'instance' => $id,
            'codegenerator' => 'prefixsuffix',
            'customcertcode_prefixsuffix_prefix' => 'NEW',
            'customcertcode_prefixsuffix_suffix' => '',
            'customcertcode_prefixsuffix_length' => '9',
        ], null);
        $this->assertSame('{"prefix":"NEW","suffix":"","length":9}', $this->get_config_json($id));

        // A generator without settings stores none.
        instance_callbacks::update_instance((object)['instance' => $id, 'codegenerator' => 'digitshyphens'], null);
        $this->assertSame('digitshyphens', $this->get_generator($id));
        $this->assertNull($this->get_config_json($id));

        // Going back to one with settings starts from the site settings, not from what was stored before.
        instance_callbacks::update_instance((object)['instance' => $id, 'codegenerator' => 'prefixsuffix'], null);
        $this->assertSame('{"prefix":"","suffix":"","length":10}', $this->get_config_json($id));
    }

    /**
     * An activity whose generator is not installed keeps its selection and settings when it is saved, and a
     * generator that is not installed cannot be chosen.
     */
    public function test_unavailable_generator_is_kept_when_an_activity_is_updated(): void {
        global $DB;

        $customcert = $this->create_certificate();
        $id = (int)$customcert->id;
        $DB->set_field('customcert', 'codegenerator', 'thirdparty', ['id' => $id]);
        $DB->set_field('customcert', 'codegeneratorconfig', '{"a":1}', ['id' => $id]);

        // The edit form submits the unavailable generator it lists when nothing else is chosen.
        $submitted = (object)['instance' => $id, 'name' => 'Renamed', 'codegenerator' => 'thirdparty'];
        instance_callbacks::update_instance($submitted, null);
        instance_callbacks::update_instance((object)['instance' => $id, 'name' => 'Renamed again'], null);
        $this->assertSame('thirdparty', $this->get_generator($id));
        $this->assertSame('{"a":1}', $this->get_config_json($id));
        $this->assertSame('Renamed again', $DB->get_field('customcert', 'name', ['id' => $id]));

        // Another that is not installed is ignored.
        instance_callbacks::update_instance((object)['instance' => $id, 'codegenerator' => 'other'], null);
        $this->assertSame('thirdparty', $this->get_generator($id));

        // Choosing an installed one replaces it.
        instance_callbacks::update_instance((object)['instance' => $id, 'codegenerator' => 'digitshyphens'], null);
        $this->assertSame('digitshyphens', $this->get_generator($id));
        $this->assertNull($this->get_config_json($id));
    }

    /**
     * The edit form is given the stored settings of the selected generator.
     */
    public function test_form_is_given_the_stored_settings(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/customcert/mod_form.php');
        require_once($CFG->libdir . '/formslib.php');
        $form = (new \ReflectionClass(\mod_customcert_mod_form::class))->newInstanceWithoutConstructor();

        $config = '{"prefix":"A","suffix":"B","length":7}';
        $values = ['update' => 5, 'codegenerator' => 'prefixsuffix', 'codegeneratorconfig' => $config];
        $form->data_preprocessing($values);
        $this->assertSame('A', $values['customcertcode_prefixsuffix_prefix']);
        $this->assertSame('B', $values['customcertcode_prefixsuffix_suffix']);
        $this->assertSame(7, $values['customcertcode_prefixsuffix_length']);

        // Nothing is given for a generator without settings or one that is not installed.
        foreach (['alphanumeric', 'thirdparty'] as $name) {
            $values = ['update' => 5, 'codegenerator' => $name, 'codegeneratorconfig' => '{"prefix":"A"}'];
            $form->data_preprocessing($values);
            $this->assertSame(['update', 'codegenerator', 'codegeneratorconfig'], array_keys($values));
        }
    }

    /**
     * The Code and QR code elements work with a generator that adds a prefix and suffix. The code on the
     * certificate is the stored code, and previews show a sample without issuing anything.
     */
    public function test_code_and_qr_code_elements_work_with_the_prefix_and_suffix_generator(): void {
        global $DB;

        $this->setAdminUser();
        $customcert = $this->create_certificate(['codegenerator' => 'prefixsuffix'] + self::PREFIXSUFFIX_FIELDS);
        [$codeelementid] = $this->add_code_elements((int)$customcert->templateid);
        $pageid = (int)$DB->get_field('customcert_elements', 'pageid', ['id' => $codeelementid]);
        $DB->insert_record('customcert_elements', (object)[
            'pageid' => $pageid,
            'element' => 'qrcode',
            'name' => 'QR',
            'data' => json_encode(['width' => 40, 'height' => 40]),
            'posx' => 10,
            'posy' => 100,
            'refpoint' => 0,
            'alignment' => 'L',
            'sequence' => 2,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        [$user, $issue] = $this->issue_to_new_user($customcert);
        $this->assertMatchesRegularExpression(self::PREFIXSUFFIX, $issue->code);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();
        $pdf = $service->generate_pdf($template, false, (int)$user->id, true);
        $this->assertSame(1, substr_count($this->get_pdf_text($pdf), $issue->code));

        $issuecount = $DB->count_records('customcert_issues');
        $preview = $this->get_pdf_text($service->generate_pdf($template, true, (int)$user->id, true));
        $this->assertSame(1, preg_match('/\[\(CERT-[A-Za-z0-9]{8}-2027\)\] TJ/', $preview));
        $this->assertSame($issuecount, $DB->count_records('customcert_issues'));

        $element = element_factory::build_with_defaults()
            ->create_from_record($DB->get_record('customcert_elements', ['id' => $codeelementid], '*', MUST_EXIST));
        $this->assertMatchesRegularExpression('/>CERT-[A-Za-z0-9]{8}-2027</', $element->render_html());
    }

    /**
     * Make the test generator installed, for the code that creates its own registry.
     */
    private function install_test_generator(): void {
        testgen::reset();
        code_generator_registry::set_override_for_testing(new code_generator_registry(
            static fn(): array => \core_component::get_plugin_list('customcertcode') + ['testgen' => '/virtual']
        ));
    }

    #[\Override]
    protected function tearDown(): void {
        code_generator_registry::set_override_for_testing(null);
        parent::tearDown();
    }

    /**
     * A generator that fails while its settings are saved does not clear the settings or change the generator of an
     * existing activity, and a new activity starts without settings.
     */
    public function test_failing_generator_does_not_clear_stored_settings(): void {
        $this->install_test_generator();
        $customcert = $this->create_certificate(['codegenerator' => 'testgen', 'customcertcode_testgen_prefix' => 'KEEP']);
        $id = (int)$customcert->id;
        $this->assertSame('{"prefix":"KEEP"}', $this->get_config_json($id));

        testgen::$failconfig = true;
        instance_callbacks::update_instance((object)[
            'instance' => $id,
            'codegenerator' => 'testgen',
            'customcertcode_testgen_prefix' => 'CHANGED',
        ], null);

        $this->assertSame('testgen', $this->get_generator($id));
        $this->assertSame('{"prefix":"KEEP"}', $this->get_config_json($id));
        $this->assertDebuggingCalled();

        $new = $this->create_certificate(['codegenerator' => 'testgen', 'customcertcode_testgen_prefix' => 'NEW']);
        $this->assertSame('testgen', $this->get_generator((int)$new->id));
        $this->assertNull($this->get_config_json((int)$new->id));
        $this->assertDebuggingCalled();
    }
}
