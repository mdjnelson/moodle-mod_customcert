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
 * Unit tests for mod_customcert lib.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2023 Diego Felipe Monroy <dfelipe.monroyc@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

use advanced_testcase;
use context_module;
use mod_customcert\service\template_service;
use moodle_exception;
use stdClass;
use tool_langimport\controller;
use core_php_time_limit;
use mod_customcert\tests\fixtures\fake_language_packs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/customcert/lib.php');
require_once($CFG->libdir . '/componentlib.class.php');
require_once(__DIR__ . '/fixtures/fake_language_packs.php');

/**
 * Unit tests for mod_customcert lib.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2023 Diego Felipe Monroy <dfelipe.monroyc@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\feature_callbacks::class, 'get_language_to_use')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_customcert_get_language_to_use')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\feature_callbacks::class, 'apply_runtime_language')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\feature_callbacks::class, 'get_coursemodule_info')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\ajax_callbacks::class, 'output_fragment_editelement')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_customcert_apply_runtime_language')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\callback\feature_callbacks::class, 'restore_runtime_language')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_customcert_restore_runtime_language')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_customcert_output_fragment_editelement')]
#[\PHPUnit\Framework\Attributes\CoversFunction('customcert_get_coursemodule_info')]
final class lib_test extends advanced_testcase {
    use fake_language_packs;

    #[\Override]
    protected function setUp(): void {
        $this->resetAfterTest();
        parent::setUp();
    }

    #[\Override]
    protected function tearDown(): void {
        $this->remove_fake_language_packs();
        parent::tearDown();
    }

    /**
     * Tests apply_runtime_language() with valid and invalid languages.
     */
    public function test_mod_customcert_apply_runtime_language(): void {
        global $USER;

        $user1 = $this->getDataGenerator()->create_user();
        $USER = $user1;

        // 1) Not installed: should NOT switch.
        $this->assertFalse(mod_customcert_apply_runtime_language('pt_br'));

        // 2) English usually installed: switching to current language is a no-op.
        $current = current_language();
        $this->assertFalse(mod_customcert_apply_runtime_language($current));

        // 3) Install a single non-English language and verify switching works.
        $this->install_languages(['cs']);
        if (!array_key_exists('cs', get_string_manager()->get_list_of_translations())) {
            $this->markTestSkipped('Czech language pack could not be installed (no network access?)');
        }
        $this->assertTrue(mod_customcert_apply_runtime_language('cs'));
    }

    /**
     * Test get language to use certificate language.
     */
    public function test_get_language_to_use_precedence_cert_forced(): void {
        global $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->ensure_base_langs();

        $user = $this->getDataGenerator()->create_user(['lang' => 'es']);
        $USER = $user;

        $customcert = (object)[
            'language' => 'es_co', // Cert forces Colombian Spanish.
        ];

        $resolved = mod_customcert_get_language_to_use($customcert, $user, 'fr');
        $this->assertSame('es_co', $resolved);
    }

    /**
     * Test get language to use course language.
     */
    public function test_get_language_to_use_precedence_course_when_cert_empty(): void {
        global $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->ensure_base_langs();

        $user = $this->getDataGenerator()->create_user(['lang' => 'es']);
        $USER = $user;

        $customcert = (object)[
            'language' => '', // Use user preferences.
        ];

        $resolved = mod_customcert_get_language_to_use($customcert, $user, 'fr');
        $this->assertSame('fr', $resolved);
    }

    /**
     * Test what language to use when cert and course is empty.
     */
    public function test_get_language_to_use_user_when_cert_and_course_empty(): void {
        global $USER;

        $this->resetAfterTest();

        // Use a plain object — mod_customcert_get_language_to_use only reads $user->lang;
        // no DB user or installed language pack is required.
        $user = (object)['lang' => 'es'];
        $USER = $user;

        $customcert = (object)[
            'language' => '',
        ];

        $resolved = mod_customcert_get_language_to_use($customcert, $user, null);
        $this->assertSame('es', $resolved);
    }

    /**
     * Test that site default is used when everything else is empty.
     */
    public function test_get_language_to_use_site_default_when_all_empty(): void {
        global $CFG, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->ensure_base_langs();

        $user = $this->getDataGenerator()->create_user(['lang' => '']);
        $USER = $user;

        $customcert = (object)['language' => ''];

        $resolved = mod_customcert_get_language_to_use($customcert, $user, null);
        $this->assertSame($CFG->lang, $resolved);
    }

    /**
     * Test that we use the global user when user is not passed.
     */
    public function test_get_language_to_use_defaults_to_global_user_when_user_null(): void {
        global $USER;

        $this->resetAfterTest();

        // Use a plain object — mod_customcert_get_language_to_use only reads $USER->lang;
        // no DB user or installed language pack is required.
        $user = (object)['lang' => 'es'];
        $USER = $user;

        $customcert = (object)['language' => ''];

        $resolved = mod_customcert_get_language_to_use($customcert, null, null);
        $this->assertSame('es', $resolved);
    }

    /**
     * Test we do not switch language if it is already active.
     */
    public function test_apply_runtime_language_noop_for_same_language(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $current = current_language();
        $forced = mod_customcert_apply_runtime_language($current);
        $this->assertFalse($forced, 'Should not switch when language is already active.');
    }

    /**
     * Test we do not switch language if it is invalid.
     */
    public function test_apply_runtime_language_invalid_code_is_ignored(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $before = current_language();
        $forced = mod_customcert_apply_runtime_language('xx_invalid');
        $this->assertFalse($forced);
        $this->assertSame($before, current_language());
    }

    /**
     * Test we switch and can restore language successfully.
     */
    public function test_apply_runtime_language_switch_and_restore(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->install_languages(['cs']);

        if (!array_key_exists('cs', get_string_manager()->get_list_of_translations())) {
            $this->markTestSkipped('Czech language pack could not be installed (no network access?)');
        }

        $before = current_language();

        $forced = mod_customcert_apply_runtime_language('cs');
        $this->assertTrue($forced);
        $this->assertSame('cs', current_language());

        // Restore to before.
        $restored = mod_customcert_apply_runtime_language($before);
        $this->assertTrue($restored);
        $this->assertSame($before, current_language());
    }

    /**
     * A captured forced language override is restored, and an empty one clears it.
     */
    public function test_restore_runtime_language(): void {
        global $SESSION;

        $this->install_fake_languages(['es', 'fr']);
        $this->setUser($this->getDataGenerator()->create_user(['lang' => 'fr']));

        force_current_language('');
        mod_customcert_restore_runtime_language('es');
        $this->assertSame('es', $SESSION->forcelang);
        $this->assertSame('es', current_language());

        mod_customcert_restore_runtime_language('');
        $this->assertSame('', $SESSION->forcelang);
        $this->assertSame('fr', current_language());
    }

    /**
     * A captured forced language override is restored when the site does not offer the language.
     */
    public function test_restore_runtime_language_not_offered(): void {
        global $CFG, $SESSION;

        $this->install_fake_languages(['es', 'fr', 'de']);
        $this->setUser($this->getDataGenerator()->create_user(['lang' => 'fr']));
        $originallanglist = $CFG->langlist ?? null;
        $CFG->langlist = 'es,fr';
        get_string_manager(true);

        try {
            $this->assertArrayNotHasKey('de', get_string_manager()->get_list_of_translations());
            force_current_language('es');
            // Core declines a language that is not offered, which is why it cannot restore one.
            force_current_language('de');
            $this->assertSame('es', $SESSION->forcelang);

            mod_customcert_restore_runtime_language('de');

            $this->assertSame('de', $SESSION->forcelang);
            $this->assertSame('de', current_language());
        } finally {
            if ($originallanglist === null) {
                unset($CFG->langlist);
            } else {
                $CFG->langlist = $originallanglist;
            }
            get_string_manager(true);
        }
    }

    /**
     * Session language is only honoured when requested, installed and not overridden by forced languages.
     */
    public function test_get_language_to_use_session_language(): void {
        global $CFG, $SESSION;

        $this->install_fake_languages(['es', 'fr', 'de']);
        $current = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($current);
        $none = (object)['language' => ''];

        $SESSION->lang = 'es';
        // Not requested: profile wins.
        $this->assertSame('fr', mod_customcert_get_language_to_use($none, $current, null));
        // Requested for the current user: session beats profile.
        $this->assertSame('es', mod_customcert_get_language_to_use($none, $current, null, true));
        // Requested without an explicit user falls back to the current user.
        $this->assertSame('es', mod_customcert_get_language_to_use($none, null, null, true));
        // Forced course and activity languages beat the session.
        $this->assertSame('de', mod_customcert_get_language_to_use($none, $current, 'de', true));
        $this->assertSame('fr', mod_customcert_get_language_to_use((object)['language' => 'fr'], $current, 'de', true));
        // Invalid or missing session language falls through.
        $SESSION->lang = 'zz';
        $this->assertSame('fr', mod_customcert_get_language_to_use($none, $current, null, true));
        unset($SESSION->lang);
        $this->assertSame('fr', mod_customcert_get_language_to_use($none, $current, null, true));
        // Site default when nothing else applies.
        $SESSION->lang = '';
        $nolang = (object)['id' => $current->id, 'lang' => ''];
        $this->assertSame($CFG->lang, mod_customcert_get_language_to_use($none, $nolang, null, true));
    }

    /**
     * Session language is ignored for any user other than the current user.
     */
    public function test_get_language_to_use_session_language_ignored_for_other_users(): void {
        global $SESSION;

        $this->install_fake_languages(['es', 'fr']);
        $current = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $other = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $none = (object)['language' => ''];

        $this->setUser($current);
        $SESSION->lang = 'es';
        $this->assertSame('es', mod_customcert_get_language_to_use($none, $current, null, true));
        $this->assertSame('fr', mod_customcert_get_language_to_use($none, $other, null, true));

        // Not logged in: no current user to match.
        $this->setUser(0);
        $SESSION->lang = 'es';
        $this->assertSame('fr', mod_customcert_get_language_to_use($none, $other, null, true));
    }

    /**
     * Resolver may return a code that is not installed; apply() decides if it can switch.
     */
    public function test_resolve_returns_uninstalled_code_but_apply_refuses(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $user = (object)['lang' => 'xx_notinstalled']; // Avoid create_user() cleaning.
        $customcert = (object)['language' => ''];

        $resolved = mod_customcert_get_language_to_use($customcert, $user, null);
        $this->assertSame('xx_notinstalled', $resolved);

        $before = current_language();
        $forced = mod_customcert_apply_runtime_language($resolved);
        $this->assertFalse($forced);
        $this->assertSame($before, current_language());
    }

    /**
     * Install language packs by lang codes.
     *
     * @param array $codes
     * @return bool
     */
    private function install_languages(array $codes): bool {
        core_php_time_limit::raise();
        get_string_manager()->reset_caches();

        $controller = new controller();
        try {
            $controller->install_languagepacks($codes);
            return true;
        } catch (moodle_exception $e) {
            $this->assertInstanceOf(moodle_exception::class, $e);
        }

        return false;
    }

    /**
     * Ensures the base set of language packs are installed.
     */
    private function ensure_base_langs(): void {
        // Only what we truly need for test coverage.
        $this->install_languages(['es', 'fr', 'cs']);
    }

    /**
     * Helper to create a customcert with a template, page, and element.
     *
     * @param stdClass $course
     * @return array [$customcert, $pageid, $elementid, $templateid, $context]
     */
    private function create_cert_with_element(stdClass $course): array {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $templaterecord = $DB->get_record('customcert_templates', ['id' => $customcert->templateid], '*', MUST_EXIST);
        $template = template::from_record($templaterecord);

        $service = template_service::create();
        $pageid = $service->add_page($template);

        $element = new stdClass();
        $element->pageid = $pageid;
        $element->name = 'Test element';
        $element->element = 'text';
        $element->sequence = 1;
        $element->timecreated = time();
        $element->timemodified = time();
        $elementid = $DB->insert_record('customcert_elements', $element);

        $context = context_module::instance($customcert->cmid);
        return [$customcert, $pageid, $elementid, (int)$customcert->templateid, $context];
    }

    /**
     * Test that mod_customcert_output_fragment_editelement throws when the element
     * belongs to a different template (cross-template access attempt).
     */
    public function test_output_fragment_editelement_cross_template_denied(): void {
        $this->setAdminUser();

        // Course A — attacker has access to this template.
        $coursea = $this->getDataGenerator()->create_course();
        [, , , $templateida, $contexta] = $this->create_cert_with_element($coursea);

        // Course B — element belongs here.
        $courseb = $this->getDataGenerator()->create_course();
        [, , $elementidb] = $this->create_cert_with_element($courseb);

        // Pass Course A's templateid but Course B's elementid.
        $args = [
            'elementid'  => $elementidb,
            'templateid' => $templateida,
            'context'    => $contexta,
        ];

        $this->expectException(moodle_exception::class);
        mod_customcert_output_fragment_editelement($args);
    }

    /**
     * Test that mod_customcert_output_fragment_editelement succeeds when the element
     * belongs to the supplied template.
     */
    public function test_output_fragment_editelement_same_template_allowed(): void {
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        [, , $elementid, $templateid, $context] = $this->create_cert_with_element($course);
        $args = [
            'elementid'  => $elementid,
            'templateid' => $templateid,
            'context'    => $context,
        ];

        // Should not throw — element belongs to the same template.
        $html = mod_customcert_output_fragment_editelement($args);
        $this->assertIsString($html);
    }

    /**
     * Test that mod_customcert_output_fragment_editelement rejects a user who can view the
     * certificate but cannot manage it.
     */
    public function test_output_fragment_editelement_rejects_view_only_capability(): void {
        $course = $this->getDataGenerator()->create_course();
        [, , $elementid, $templateid, $context] = $this->create_cert_with_element($course);

        // A plain enrolled student has mod/customcert:view but not mod/customcert:manage.
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->setUser($student);

        $args = [
            'elementid'  => $elementid,
            'templateid' => $templateid,
            'context'    => $context,
        ];

        $this->expectException('required_capability_exception');
        mod_customcert_output_fragment_editelement($args);
    }

    /**
     * Test that mod_customcert_output_fragment_editelement rejects a missing required argument
     * as an invalid parameter.
     *
     * @param string $argument Name of the argument to remove.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missing_editelement_argument_provider')]
    public function test_output_fragment_editelement_rejects_missing_argument(string $argument): void {
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        [, , $elementid, $templateid, $context] = $this->create_cert_with_element($course);
        $args = [
            'elementid'  => $elementid,
            'templateid' => $templateid,
            'context'    => $context,
        ];
        unset($args[$argument]);

        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage($argument);
        mod_customcert_output_fragment_editelement($args);
    }

    /**
     * Required editelement fragment arguments.
     *
     * @return array
     */
    public static function missing_editelement_argument_provider(): array {
        return [
            'elementid' => ['elementid'],
            'templateid' => ['templateid'],
        ];
    }

    /**
     * Test that the description is exposed on the course page only when "showdescription" is enabled.
     */
    public function test_get_coursemodule_info_description(): void {
        $course = $this->getDataGenerator()->create_course();
        $shown = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'intro' => 'Shown description',
            'showdescription' => 1,
        ]);
        $hidden = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'intro' => 'Hidden description',
            'showdescription' => 0,
        ]);

        $info = customcert_get_coursemodule_info(get_coursemodule_from_id('customcert', $shown->cmid, 0, false, MUST_EXIST));
        $this->assertStringContainsString('Shown description', $info->content);

        $info = customcert_get_coursemodule_info(get_coursemodule_from_id('customcert', $hidden->cmid, 0, false, MUST_EXIST));
        $this->assertEmpty($info->content);
    }
}
