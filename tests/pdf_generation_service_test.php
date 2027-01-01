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
use mod_customcert\service\element_factory;
use mod_customcert\service\pdf_generation_service;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\tests\fixtures\fake_language_packs;
use mod_customcert\tests\fixtures\language_recording_template;
use mod_customcert\tests\fixtures\throwing_template;
use context_system;
use filter_manager;
use ReflectionProperty;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/fake_language_packs.php');

/**
 * Tests for the PDF generation service.
 *
 * @package   mod_customcert
 * @category  test
 * @copyright 2026 Mark Nelson <mdjnelson@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\pdf_generation_service::class, 'generate_pdf')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\pdf_generation_service::class, 'create_preview_pdf')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\mod_customcert\service\pdf_generation_service::class, 'compute_filename_for_user')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_text\element::class, 'render_html')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_image\element::class, 'render')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_qrcode\element::class, 'render')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\customcertelement_userpicture\element::class, 'render')]
final class pdf_generation_service_test extends advanced_testcase {
    use fake_language_packs;

    /** @var array Shutdown callbacks registered before the test, which create_preview_pdf() may add to. */
    private array $originalshutdowncallbacks = [];

    #[\Override]
    public function setUp(): void {
        $this->resetAfterTest();

        parent::setUp();
        $this->originalshutdowncallbacks = (new ReflectionProperty(\core_shutdown_manager::class, 'callbacks'))->getValue();
    }

    #[\Override]
    public function tearDown(): void {
        global $SESSION;

        // Do not leave a preview's language, or its shutdown restore, behind for other tests.
        (new ReflectionProperty(\core_shutdown_manager::class, 'callbacks'))->setValue(null, $this->originalshutdowncallbacks);
        unset($SESSION->forcelang);
        $this->remove_fake_language_packs();
        parent::tearDown();
    }

    /**
     * Generate a PDF and return the language that was active during generation.
     *
     * @param stdClass $customcert Module record.
     * @param int $userid Recipient.
     * @param bool $usesessionlang Interactive opt-in.
     * @return string
     */
    private function generate_and_record_language(stdClass $customcert, int $userid, bool $usesessionlang): string {
        require_once(__DIR__ . '/fixtures/language_recording_template.php');

        $base = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $template = new language_recording_template($base->get_id(), $base->get_name(), $base->get_contextid());
        pdf_generation_service::create()->generate_pdf($template, true, $userid, true, $usesessionlang);
        return $template->recordedlanguage;
    }

    /**
     * Create a course and certificate with the given forced languages.
     *
     * @param string $activitylang
     * @param string $courselang
     * @return stdClass
     */
    private function create_certificate(string $activitylang = '', string $courselang = ''): stdClass {
        $course = $this->getDataGenerator()->create_course(['lang' => $courselang]);
        return $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'language' => $activitylang,
        ]);
    }

    /**
     * Provides session/profile/forced language scenarios for generate_pdf().
     *
     * @return array
     */
    public static function generate_pdf_language_provider(): array {
        return [
            'session beats profile (self, interactive)' => ['', '', 'es', 'fr', true, true, 'es'],
            'english session beats french profile' => ['', '', 'en', 'fr', true, true, 'en'],
            'activity beats session' => ['de', '', 'es', 'fr', true, true, 'de'],
            'course beats session' => ['', 'de', 'es', 'fr', true, true, 'de'],
            'activity beats course' => ['fr', 'de', 'es', 'es', true, true, 'fr'],
            'no session language falls back to profile' => ['', '', '', 'fr', true, true, 'fr'],
            'uninstalled session language falls back to profile' => ['', '', 'zz', 'fr', true, true, 'fr'],
            'no profile language falls back to site default' => ['', '', '', '', true, true, 'en'],
            'not opted in ignores session even for same user' => ['', '', 'es', 'fr', false, true, 'fr'],
            'other user ignores session' => ['', '', 'es', 'fr', true, false, 'fr'],
            'course language used without session' => ['', 'de', '', 'fr', false, true, 'de'],
        ];
    }

    /**
     * Language resolution for generate_pdf() across interactive and recipient-based scenarios.
     *
     * @param string $activitylang
     * @param string $courselang
     * @param string $sessionlang
     * @param string $profilelang
     * @param bool $usesessionlang
     * @param bool $isself Whether the recipient is the logged-in user.
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('generate_pdf_language_provider')]
    public function test_generate_pdf_language_resolution(
        string $activitylang,
        string $courselang,
        string $sessionlang,
        string $profilelang,
        bool $usesessionlang,
        bool $isself,
        string $expected
    ): void {
        global $SESSION;

        $this->install_fake_languages(['fr', 'es', 'de']);
        $recipient = $this->getDataGenerator()->create_user(['lang' => $profilelang]);
        $viewer = $isself ? $recipient : $this->getDataGenerator()->create_user(['lang' => 'de']);
        $this->setUser($viewer);
        $SESSION->lang = $sessionlang;
        unset($SESSION->forcelang);

        $customcert = $this->create_certificate($activitylang, $courselang);
        $original = current_language();

        $language = $this->generate_and_record_language($customcert, (int)$recipient->id, $usesessionlang);

        $this->assertSame($expected, $language);
        $this->assertSame($original, current_language());
        $this->assertEmpty($SESSION->forcelang ?? '', 'No forced language should remain.');
        $this->assertSame($sessionlang, $SESSION->lang, 'Session language must not be modified.');
        $this->assertSame($profilelang, \core_user::get_user($recipient->id)->lang, 'Profile language must not be modified.');
    }

    /**
     * An unset session language falls back cleanly.
     */
    public function test_generate_pdf_with_unset_session_language(): void {
        global $SESSION;

        $this->install_fake_languages(['fr']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        unset($SESSION->lang);

        $customcert = $this->create_certificate();

        $this->assertSame('fr', $this->generate_and_record_language($customcert, (int)$user->id, true));
    }

    /**
     * Provides the forced-language override present before generation ('' means none was set).
     *
     * @return array
     */
    public static function original_forcelang_provider(): array {
        return [
            'no forced language' => [''],
            'existing forced language' => ['de'],
        ];
    }

    /**
     * The original forced-language state is preserved after successful generation.
     *
     * @param string $originalforcelang
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('original_forcelang_provider')]
    public function test_generate_pdf_preserves_forced_language_state(string $originalforcelang): void {
        global $SESSION;

        $this->install_fake_languages(['fr', 'es', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $SESSION->lang = 'es';
        unset($SESSION->forcelang);
        $customcert = $this->create_certificate('fr');
        force_current_language($originalforcelang);

        $this->assertSame('fr', $this->generate_and_record_language($customcert, (int)$user->id, true));

        $this->assertSame($originalforcelang, $SESSION->forcelang ?? '');
    }

    /**
     * An invalid session language is not left behind as a forced language after generation.
     *
     * Moodle reports the invalid session value from current_language(), so restoration must reset the
     * forced-language override rather than try to "switch back" to it.
     */
    public function test_generate_pdf_restores_forced_language_with_invalid_session_language(): void {
        global $SESSION;

        $this->install_fake_languages(['fr']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $SESSION->lang = 'zz';
        unset($SESSION->forcelang);
        $customcert = $this->create_certificate();
        $this->assertSame('zz', current_language());

        $this->assertSame('fr', $this->generate_and_record_language($customcert, (int)$user->id, true));

        $this->assertEmpty($SESSION->forcelang ?? '');
        $this->assertSame('zz', current_language());
    }

    /**
     * The original forced-language state is preserved when generation throws.
     *
     * @param string $originalforcelang
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('original_forcelang_provider')]
    public function test_generate_pdf_preserves_forced_language_state_on_exception(string $originalforcelang): void {
        global $SESSION;

        require_once(__DIR__ . '/fixtures/throwing_template.php');

        $this->install_fake_languages(['fr', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        // The fixture expects generation to have switched to English.
        $SESSION->lang = 'fr';
        unset($SESSION->forcelang);
        $customcert = $this->create_certificate('en');
        $base = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $template = new throwing_template($base->get_id(), $base->get_name(), $base->get_contextid());
        force_current_language($originalforcelang);

        try {
            pdf_generation_service::create()->generate_pdf($template, true, (int)$user->id, true, true);
            $this->fail('Expected exception was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Intentional test exception', $exception->getMessage());
        }

        $this->assertSame($originalforcelang, $SESSION->forcelang ?? '');
    }

    /**
     * Whether generating the PDF fails after the language is switched.
     *
     * @return array
     */
    public static function generation_failure_provider(): array {
        return [
            'PDF generated' => [false],
            'PDF generation fails' => [true],
        ];
    }

    /**
     * A previously forced language is restored after generating a PDF, even when the site does not offer it.
     *
     * @param bool $fail Whether generating the PDF fails after the language is switched.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('generation_failure_provider')]
    public function test_generate_pdf_restores_forced_language_not_offered(bool $fail): void {
        global $CFG, $SESSION;

        $this->install_fake_languages(['fr', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $customcert = $this->create_certificate();
        $base = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $template = new class ($base->get_id(), $base->get_name(), $base->get_contextid()) extends template {
            /** @var string|null Language active when the context was requested during generation. */
            public ?string $recordedlanguage = null;

            /** @var bool Whether to fail once the language is switched. */
            public bool $fail = false;

            #[\Override]
            public function get_context(): \context {
                $this->recordedlanguage = current_language();
                if ($this->fail) {
                    throw new \RuntimeException('Generation failed');
                }
                return parent::get_context();
            }
        };
        $template->fail = $fail;
        force_current_language('de');
        $originallanglist = $CFG->langlist ?? null;
        $CFG->langlist = 'fr';
        get_string_manager(true);

        try {
            $this->assertArrayNotHasKey('de', get_string_manager()->get_list_of_translations());
            $message = null;
            try {
                pdf_generation_service::create()->generate_pdf($template, true, (int)$user->id, true);
            } catch (\RuntimeException $exception) {
                $message = $exception->getMessage();
            }

            $this->assertSame($fail ? 'Generation failed' : null, $message);
            // The language of the recipient was used for generating the PDF.
            $this->assertSame('fr', $template->recordedlanguage);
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
     * Provides the original forced language and whether the session language requires a switch.
     *
     * @return array
     */
    public static function preview_switch_provider(): array {
        return [
            'session language already active (no-op)' => ['', false],
            'different forced language (switch)' => ['de', true],
        ];
    }

    /**
     * create_preview_pdf() honours the session language only when opted in, and registers a shutdown
     * restore of the original forced-language state only when it actually switches language.
     *
     * @param string $originalforcelang
     * @param bool $expectswitch
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('preview_switch_provider')]
    public function test_create_preview_pdf_session_language(string $originalforcelang, bool $expectswitch): void {
        global $SESSION;

        $this->install_fake_languages(['fr', 'es', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $SESSION->lang = 'es';
        unset($SESSION->forcelang);
        $customcert = $this->create_certificate();
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();

        $callbacks = new ReflectionProperty(\core_shutdown_manager::class, 'callbacks');
        $originalcallbacks = $callbacks->getValue();
        try {
            force_current_language($originalforcelang);
            $service->create_preview_pdf($template, $user, true);
            $this->assertSame('es', current_language());

            $registered = array_slice($callbacks->getValue(), count($originalcallbacks));
            if ($expectswitch) {
                // The registered shutdown callback restores the original forced-language state.
                $this->assertCount(1, $registered);
                [$callback, $params] = $registered[0];
                $this->assertSame('mod_customcert_restore_runtime_language', $callback);
                $this->assertSame([$originalforcelang], $params);
                $callback(...$params);
                $this->assertSame($originalforcelang, $SESSION->forcelang ?? '');
            } else {
                $this->assertSame([], $registered, 'No callback expected when no switch occurs.');
                $this->assertSame($originalforcelang, $SESSION->forcelang ?? '');
            }

            // Without the opt-in the recipient's profile language is used, which always requires a switch.
            force_current_language($originalforcelang);
            $service->create_preview_pdf($template, $user);
            $this->assertSame('fr', current_language());
        } finally {
            $callbacks->setValue(null, $originalcallbacks);
            unset($SESSION->forcelang);
        }
    }

    /**
     * The shutdown restore of create_preview_pdf() restores a forced language that the site does not offer.
     */
    public function test_create_preview_pdf_shutdown_restores_forced_language_not_offered(): void {
        global $CFG, $SESSION;

        $this->install_fake_languages(['fr', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $customcert = $this->create_certificate();
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        force_current_language('de');
        $originallanglist = $CFG->langlist ?? null;
        $CFG->langlist = 'fr';
        get_string_manager(true);

        $callbacks = new ReflectionProperty(\core_shutdown_manager::class, 'callbacks');
        $originalcallbacks = $callbacks->getValue();
        try {
            $this->assertArrayNotHasKey('de', get_string_manager()->get_list_of_translations());
            pdf_generation_service::create()->create_preview_pdf($template, $user);
            $this->assertSame('fr', current_language());

            // Core may register its own shutdown functions, such as releasing locks, while the languages are rebuilt.
            $registered = array_values(array_filter(
                array_slice($callbacks->getValue(), count($originalcallbacks)),
                fn(array $registered): bool => $registered[0] === 'mod_customcert_restore_runtime_language'
            ));
            $this->assertCount(1, $registered);
            [$callback, $params] = $registered[0];
            $callback(...$params);

            $this->assertSame('de', $SESSION->forcelang);
            $this->assertSame('de', current_language());
        } finally {
            $callbacks->setValue(null, $originalcallbacks);
            if ($originallanglist === null) {
                unset($CFG->langlist);
            } else {
                $CFG->langlist = $originallanglist;
            }
            get_string_manager(true);
            unset($SESSION->forcelang);
        }
    }

    /**
     * The caller's language is restored at once, with no shutdown restore, when create_preview_pdf() fails.
     *
     * @param string $originalforcelang
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('original_forcelang_provider')]
    public function test_create_preview_pdf_restores_language_on_exception(string $originalforcelang): void {
        global $SESSION;

        require_once(__DIR__ . '/fixtures/throwing_template.php');

        $this->install_fake_languages(['fr', 'de']);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        // The fixture expects the preview to have switched to English, and throws while the PDF title is set.
        $SESSION->lang = 'fr';
        unset($SESSION->forcelang);
        $customcert = $this->create_certificate('en');
        $base = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $template = new throwing_template($base->get_id(), $base->get_name(), $base->get_contextid());
        force_current_language($originalforcelang);
        $languagebefore = current_language();

        $callbacks = new ReflectionProperty(\core_shutdown_manager::class, 'callbacks');
        $originalcallbacks = $callbacks->getValue();
        try {
            pdf_generation_service::create()->create_preview_pdf($template, $user);
            $this->fail('Expected exception was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Intentional test exception', $exception->getMessage());
            $this->assertSame($originalforcelang, $SESSION->forcelang ?? '');
            $this->assertSame($languagebefore, current_language());
            $registered = array_filter(
                array_slice($callbacks->getValue(), count($originalcallbacks)),
                fn(array $registered): bool => $registered[0] === 'mod_customcert_restore_runtime_language'
            );
            $this->assertSame([], $registered, 'Nothing is left to restore at shutdown.');
        } finally {
            $callbacks->setValue(null, $originalcallbacks);
            unset($SESSION->forcelang);
        }
    }

    /**
     * A multilingual Text element renders in the session language, not the stored profile language.
     */
    public function test_multilingual_text_element_uses_session_language(): void {
        global $DB, $SESSION;

        $this->install_fake_languages(['fr']);
        filter_set_global_state('multilang', TEXTFILTER_ON);
        $user = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $this->setUser($user);
        $SESSION->lang = 'en';
        unset($SESSION->forcelang);

        $customcert = $this->create_certificate();
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $page = $DB->get_record('customcert_pages', ['templateid' => $template->get_id()], '*', MUST_EXIST);
        $record = (object)[
            'pageid' => $page->id,
            'element' => 'text',
            'name' => 'Multilingual',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'data' => json_encode([
                'text' => '<span lang="en" class="multilang">English text</span>'
                    . '<span lang="fr" class="multilang">Texte francais</span>',
            ]),
        ];
        $record->id = $DB->insert_record('customcert_elements', $record);
        $element = element_factory::build_with_defaults()->create_from_record($record);

        $callbacks = new ReflectionProperty(\core_shutdown_manager::class, 'callbacks');
        $originalcallbacks = $callbacks->getValue();
        try {
            $service = pdf_generation_service::create();

            $service->create_preview_pdf($template, $user, true);
            $html = $element->render_html();
            $this->assertStringContainsString('English text', $html);
            $this->assertStringNotContainsString('Texte francais', $html);

            // Without the opt-in the recipient's profile language is used.
            force_current_language('');
            $service->create_preview_pdf($template, $user);
            $html = $element->render_html();
            $this->assertStringContainsString('Texte francais', $html);
            $this->assertStringNotContainsString('English text', $html);
        } finally {
            $callbacks->setValue(null, $originalcallbacks);
            unset($SESSION->forcelang);
        }
    }

    /**
     * create_preview_pdf should return a configured PDF instance without debugging notices.
     */
    public function test_create_preview_pdf_service(): void {
        global $USER;

        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));

        $service = pdf_generation_service::create();
        $pdf = $service->create_preview_pdf($template, $USER);

        $this->assertInstanceOf(certificate_pdf::class, $pdf);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Data provider for the reference point, alignment and configured width of text in a generated PDF.
     *
     * @return array
     */
    public static function generated_bullet_text_provider(): array {
        $refpoints = [
            'top centre' => element_helper::CUSTOMCERT_REF_POINT_TOPCENTER,
            'top right' => element_helper::CUSTOMCERT_REF_POINT_TOPRIGHT,
        ];
        $cases = [];
        foreach ($refpoints as $refname => $refpoint) {
            foreach (['L', 'C', 'R'] as $alignment) {
                // The text is drawn 125.27mm wide.
                foreach (['automatic width' => 0, 'width of 126mm' => 126] as $widthname => $width) {
                    $cases["$refname $alignment $widthname"] = [$refpoint, $alignment, $width];
                }
            }
        }
        return $cases;
    }

    /**
     * Test that a generated PDF keeps text with bullets on as many lines as the same text without bullets.
     *
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param int $width Configured width.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('generated_bullet_text_provider')]
    public function test_generated_pdf_does_not_wrap_text_with_bullets(int $refpoint, string $alignment, int $width): void {
        $this->setAdminUser();
        $bulletlines = $this->count_text_lines_in_generated_pdf('@@w@%WWW• %WWW', $refpoint, $alignment, $width);
        $hyphenlines = $this->count_text_lines_in_generated_pdf('@@w@%WWW- %WWW', $refpoint, $alignment, $width);

        $this->assertSame(1, $hyphenlines);
        $this->assertSame($hyphenlines, $bulletlines);
    }

    /**
     * Generates a PDF with a single text element and counts the lines of text in it.
     *
     * @param string $text The text.
     * @param int $refpoint Reference point.
     * @param string $alignment Alignment.
     * @param int $width Configured width.
     * @return int
     */
    private function count_text_lines_in_generated_pdf(string $text, int $refpoint, string $alignment, int $width): int {
        global $DB, $USER;

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $page = $DB->get_record('customcert_pages', ['templateid' => $template->get_id()], '*', MUST_EXIST);
        $DB->insert_record('customcert_elements', (object) [
            'pageid' => $page->id,
            'element' => 'text',
            'name' => 'Text',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'posx' => 150,
            'posy' => 50,
            'refpoint' => $refpoint,
            'alignment' => $alignment,
            'data' => json_encode(['text' => $text, 'font' => 'helvetica', 'fontsize' => 30, 'width' => $width]),
        ]);

        $pdfstring = pdf_generation_service::create()->generate_pdf($template, true, (int)$USER->id, true);

        // TCPDF compresses the page content, and shows each line of text with one TJ operator. Every line of the text has
        // WWW in it.
        $lines = 0;
        preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdfstring, $streams);
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            $lines += preg_match_all('~\[\([^\n]*WWW[^\n]*\)\]\s*TJ~', $content === false ? $stream : $content);
        }
        return $lines;
    }

    /**
     * generate_pdf should produce a PDF string when returning output and avoid debugging.
     */
    public function test_generate_pdf_service_preview_returns_string(): void {
        global $DB, $USER;

        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();

        // Ensure at least one element exists for rendering.
        $page = $DB->get_record('customcert_pages', ['templateid' => $template->get_id()], '*', MUST_EXIST);
        $DB->insert_record('customcert_elements', (object) [
            'pageid' => $page->id,
            'element' => 'text',
            'name' => 'Sample',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'data' => '',
        ]);

        $pdfstring = $service->generate_pdf($template, true, (int)$USER->id, true);

        $this->assertIsString($pdfstring);
        $this->assertNotEmpty($pdfstring);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Get a text entry (such as /Title or /Lang) stored in a PDF string.
     *
     * @param string $pdfstring
     * @param string $key The entry name, without the slash.
     * @return string|null The value as UTF-8, or null if the PDF has no such entry.
     */
    private function get_pdf_text(string $pdfstring, string $key): ?string {
        if (!preg_match('~/' . $key . ' \(((?:\\\\.|[^\\\\)])*)\)~s', $pdfstring, $matches)) {
            return null;
        }
        // The value is a UTF-16BE string with a byte order mark, escaped as a PDF string.
        $raw = preg_replace('~\\\\([()\\\\])~', '$1', $matches[1]);
        return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    }

    /**
     * Get the document title stored in a PDF string.
     *
     * @param string $pdfstring
     * @return string|null The title as UTF-8, or null if the PDF has no title.
     */
    private function get_pdf_title(string $pdfstring): ?string {
        return $this->get_pdf_text($pdfstring, 'Title');
    }

    /**
     * Rendered and preview PDFs ask viewers to show a readable title, not the file name.
     */
    public function test_pdfs_request_display_of_document_title(): void {
        global $DB, $USER;

        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $name = 'Zoë & Co certificate';
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'name' => $name,
            'usecustomfilename' => 1,
            'customfilenamepattern' => 'Award-{LAST_NAME}',
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $recipient = $this->getDataGenerator()->create_user(['lastname' => 'Lovelace']);
        $DB->insert_record('customcert_issues', (object) [
            'customcertid' => $customcert->id,
            'userid' => $recipient->id,
            'code' => 'CODE123',
            'timecreated' => time(),
            'emailed' => 0,
        ]);

        $service = pdf_generation_service::create();
        $preview = $service->create_preview_pdf($template, $USER);
        $preview->AddPage();

        $pdfs = [
            'generated' => $service->generate_pdf($template, false, (int)$recipient->id, true),
            'generated preview' => $service->generate_pdf($template, true, (int)$USER->id, true),
            'editor preview' => $preview->Output('preview.pdf', 'S'),
        ];
        foreach ($pdfs as $type => $pdfstring) {
            $this->assertMatchesRegularExpression('~/ViewerPreferences <<[^>]*/DisplayDocTitle true~', $pdfstring, $type);
            $this->assertSame($name, $this->get_pdf_title($pdfstring), $type);
        }

        // The file name still follows the custom pattern, and does not leak into the title.
        $this->assertSame('Award-Lovelace.pdf', $service->compute_filename_for_user($template, $recipient, $customcert));
        $this->assertDebuggingNotCalled();
    }

    /**
     * The document title and language use the language of the recipient, or the one forced on the certificate.
     */
    public function test_pdf_title_uses_recipient_language(): void {
        global $CFG;

        $this->install_fake_languages(['fr']);
        $CFG->stringfilters = 'multilang';
        $CFG->filterall = 1;
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_manager::reset_caches();

        $this->setAdminUser();
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
            'name' => '<span lang="en" class="multilang">English title</span>'
                . '<span lang="fr" class="multilang">Titre français</span>',
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $french = $this->getDataGenerator()->create_user(['lang' => 'fr']);
        $english = $this->getDataGenerator()->create_user(['lang' => 'en']);

        $forced = $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
            'name' => $customcert->name,
            'language' => 'fr',
        ]);
        $forcedtemplate = template::from_record((new template_repository())->get_by_id_or_fail((int)$forced->templateid));

        $service = pdf_generation_service::create();
        $cases = [
            'french recipient' => [$template, $french, 'Titre français', 'fr'],
            'english recipient' => [$template, $english, 'English title', 'en'],
            'forced language' => [$forcedtemplate, $english, 'Titre français', 'fr'],
        ];
        foreach ($cases as $case => [$casetemplate, $recipient, $title, $lang]) {
            $generated = $service->generate_pdf($casetemplate, true, (int)$recipient->id, true);
            $this->assertSame($title, $this->get_pdf_title($generated), "$case: generated title");
            $this->assertSame($lang, $this->get_pdf_text($generated, 'Lang'), "$case: generated language");

            $preview = $service->create_preview_pdf($casetemplate, $recipient);
            $preview->AddPage();
            $previewstring = $preview->Output('preview.pdf', 'S');
            $this->assertSame($title, $this->get_pdf_title($previewstring), "$case: editor preview title");
            $this->assertSame($lang, $this->get_pdf_text($previewstring, 'Lang'), "$case: editor preview language");
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * Provides activity names that are not plain text, and the PDF title expected for each.
     *
     * @return array
     */
    public static function plain_text_title_provider(): array {
        return [
            'markup and entities' => ['<strong>Annual &amp; Awards</strong>', 'Annual & Awards'],
            'quotes' => ['&quot;Quoted&quot; &#039;title&#039;', '"Quoted" \'title\''],
            'nothing left after stripping' => ['<em></em>', null],
        ];
    }

    /**
     * The document title is plain text, even when the site keeps HTML in activity names.
     *
     * @param string $name
     * @param string|null $expected The expected title, or null for the localised default.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('plain_text_title_provider')]
    public function test_pdf_title_is_plain_text(string $name, ?string $expected): void {
        global $CFG, $USER;

        $CFG->formatstringstriptags = false;
        $this->setAdminUser();
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
            'name' => $name,
        ]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();

        $preview = $service->create_preview_pdf($template, $USER);
        $preview->AddPage();
        $pdfs = [
            'generated' => $service->generate_pdf($template, true, (int)$USER->id, true),
            'editor preview' => $preview->Output('preview.pdf', 'S'),
        ];
        foreach ($pdfs as $type => $pdfstring) {
            $this->assertSame($expected ?? get_string('certificate', 'customcert'), $this->get_pdf_title($pdfstring), $type);
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * System templates without a backing customcert record should still generate PDFs and safe filenames.
     */
    public function test_generate_pdf_system_template_without_customcert(): void {
        global $DB, $USER, $CFG;

        require_once($CFG->libdir . '/filelib.php');

        $this->setAdminUser();

        $template = template::create('System/Template Name', context_system::instance()->id);
        $templateservice = template_service::create();
        $pageid = $templateservice->add_page($template);

        $DB->insert_record('customcert_elements', (object) [
            'pageid' => $pageid,
            'element' => 'text',
            'name' => 'Sample',
            'sequence' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'data' => '',
        ]);

        $service = pdf_generation_service::create();
        $pdfstring = $service->generate_pdf($template, true, (int)$USER->id, true);

        $this->assertIsString($pdfstring);
        $this->assertNotEmpty($pdfstring);
        $filename = $service->compute_filename_for_user($template, $USER, null);

        $this->assertStringEndsWith('.pdf', $filename);
        $this->assertStringContainsString('System', $filename);
        $this->assertStringContainsString('Template', $filename);
        $this->assertStringNotContainsString('/', $filename);
        $this->assertDebuggingNotCalled();
    }

    /**
     * compute_filename_for_user should honour custom filename patterns without debugging.
     */
    public function test_compute_filename_for_user_service(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/group/lib.php');

        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course([
            'shortname' => 'COURSE101',
            'fullname' => 'Course 101',
        ]);

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'usecustomfilename' => 1,
            'customfilenamepattern' => '{FIRST_NAME}-{LAST_NAME}-{COURSE_SHORT_NAME}-{ISSUE_DATE}-{GROUP_NAME}',
        ]);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $service = pdf_generation_service::create();

        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
        ]);

        // Enrol the user so group membership is returned by group APIs.
        $this->getDataGenerator()->enrol_user($user->id, $course->id);

        // Add a group and membership to exercise GROUP_NAME replacement.
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'GroupX']);
        groups_add_member($group->id, $user->id);

        // Seed an issue so ISSUE_DATE comes from the record.
        $issuedate = 1700000000;
        $DB->insert_record('customcert_issues', (object) [
            'customcertid' => $customcert->id,
            'userid' => $user->id,
            'code' => 'CODE123',
            'timecreated' => $issuedate,
            'emailed' => 0,
        ]);

        $customcertrecord = $DB->get_record('customcert', ['id' => $customcert->id]);
        $filename = $service->compute_filename_for_user($template, $user, $customcertrecord);

        $expecteddate = date('Y-m-d', $issuedate);
        // Sanitisation uses hyphens from the pattern and replaces spaces with underscores.
        $this->assertStringStartsWith('Ada-Lovelace-COURSE101-' . $expecteddate . '-GroupX', $filename);
        $this->assertStringEndsWith('.pdf', $filename);
        $this->assertDebuggingNotCalled();
    }

    /**
     * image, qrcode and userpicture elements must render on a real PDF without error or debugging.
     *
     * This is a regression test for the PDF rendering bug where a $renderer branch in render()
     * caused these elements to fall back to HTML rendering instead of using the pdf object directly.
     */
    public function test_image_qrcode_userpicture_render_on_pdf_without_error(): void {
        global $DB, $USER;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $customcert = $this->getDataGenerator()->create_module('customcert', ['course' => $course->id]);
        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$customcert->templateid));
        $page = $DB->get_record('customcert_pages', ['templateid' => $template->get_id()], '*', MUST_EXIST);
        // Insert image, qrcode and userpicture elements with no data — render() must return early cleanly.
        foreach (['image', 'qrcode', 'userpicture'] as $seq => $type) {
            $DB->insert_record('customcert_elements', (object) [
                'pageid' => $page->id,
                'element' => $type,
                'name' => $type,
                'sequence' => $seq + 1,
                'timecreated' => time(),
                'timemodified' => time(),
                'data' => null,
            ]);
        }
        $service = pdf_generation_service::create();
        $pdfstring = $service->generate_pdf($template, true, (int)$USER->id, true);
        $this->assertIsString($pdfstring);
        $this->assertNotEmpty($pdfstring);
        $this->assertDebuggingNotCalled();
    }

    /**
     * compute_filename_for_user should drop GROUP_NAME when no course/group data is available.
     */
    public function test_compute_filename_for_user_without_group_data(): void {
        $this->setAdminUser();

        $template = template::create('No Group', context_system::instance()->id);
        $service = pdf_generation_service::create();

        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'NoGroup',
            'lastname' => 'User',
        ]);

        $customcert = (object) [
            'id' => 123,
            'course' => 0,
            'usecustomfilename' => 1,
            'customfilenamepattern' => '{FIRST_NAME}-{GROUP_NAME}-{ISSUE_DATE}',
        ];

        $filename = $service->compute_filename_for_user($template, $user, $customcert);

        $this->assertStringEndsWith('.pdf', $filename);
        $this->assertStringNotContainsString('{GROUP_NAME}', $filename);
        $this->assertStringContainsString('NoGroup--', $filename);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Test that the runtime language is restored even if an exception occurs during PDF generation.
     */
    public function test_generate_pdf_restores_language_on_exception(): void {
        global $CFG, $USER;

        require_once(__DIR__ . '/fixtures/throwing_template.php');

        $this->setAdminUser();

        // Mimic an installed language pack without requiring the real pack in CI.
        $langdir = $CFG->dataroot . '/lang/fr';
        $createdlangdir = !is_dir($langdir);
        if ($createdlangdir) {
            mkdir($langdir, 0777, true);
        }
        get_string_manager()->reset_caches(true);

        $course = $this->getDataGenerator()->create_course();
        // Force English on the certificate so generation switches away from 'fr'.
        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $course->id,
            'language' => 'en',
        ]);

        $basetemplate = template::from_record(
            (new template_repository())->get_by_id_or_fail((int)$customcert->templateid)
        );

        // Throw after the runtime language switch (filename computation calls get_context()).
        // The named fixture verifies the switch actually happened before the failure point.
        $template = new throwing_template(
            $basetemplate->get_id(),
            $basetemplate->get_name(),
            $basetemplate->get_contextid()
        );

        $service = pdf_generation_service::create();
        $originallanguage = current_language();

        try {
            force_current_language('fr');
            $this->assertSame('fr', current_language());

            $exceptionthrown = false;
            try {
                $service->generate_pdf($template, true, (int)$USER->id, true);
            } catch (\RuntimeException $exception) {
                $exceptionthrown = true;
                $this->assertSame('Intentional test exception', $exception->getMessage());
                // Production finally must restore the pre-generation language.
                $this->assertSame('fr', current_language());
            }

            $this->assertTrue($exceptionthrown, 'Expected RuntimeException was not thrown during PDF generation.');
        } finally {
            force_current_language($originallanguage);

            if ($createdlangdir && is_dir($langdir)) {
                rmdir($langdir);
            }

            get_string_manager()->reset_caches(true);
        }
    }
}
