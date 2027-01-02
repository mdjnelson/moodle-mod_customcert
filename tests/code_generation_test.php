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
 * Tests for the generation of certificate codes by the issue service.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert;

use advanced_testcase;
use core_component;
use customcertcode_testgen\generator as testgen;
use mod_customcert\code\generator_context;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\tests\fixtures\recording_lock_factory;
use mod_customcert\service\code_generator_registry;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/customcertcode_testgen/generator.php');
require_once(__DIR__ . '/fixtures/recording_lock_factory.php');

/**
 * Tests for the generation of certificate codes by the issue service.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(certificate_issue_service::class)]
final class code_generation_test extends advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        testgen::reset();
    }

    /**
     * The issue service, which also finds the test generator as if it were an installed plugin.
     *
     * @param callable|null $timeprovider
     * @param recording_lock_factory|null $codelocks The locks for allocating codes.
     * @param callable|null $monotonicclock
     * @param recording_lock_factory|null $issuelocks The locks for each certificate and user.
     * @return certificate_issue_service
     */
    private function service(
        ?callable $timeprovider = null,
        ?recording_lock_factory $codelocks = null,
        ?callable $monotonicclock = null,
        ?recording_lock_factory $issuelocks = null
    ): certificate_issue_service {
        global $DB;

        $registry = new code_generator_registry(
            static fn(): array => core_component::get_plugin_list('customcertcode') + ['testgen' => '/virtual']
        );

        return new certificate_issue_service($DB, $timeprovider, $issuelocks, $registry, $codelocks, $monotonicclock);
    }

    /**
     * Create an activity that uses the test generator.
     *
     * @param string $generator The generator.
     * @param array|null $config Its settings.
     * @return stdClass
     */
    private function create_certificate(string $generator = 'testgen', ?array $config = null): stdClass {
        global $DB;

        $customcert = $this->getDataGenerator()->create_module('customcert', [
            'course' => $this->getDataGenerator()->create_course()->id,
        ]);
        $DB->set_field('customcert', 'codegenerator', $generator, ['id' => $customcert->id]);
        $json = $config === null ? null : json_encode($config);
        $DB->set_field('customcert', 'codegeneratorconfig', $json, ['id' => $customcert->id]);

        return $customcert;
    }

    /**
     * Data provider of codes and whether they can be stored and verified.
     *
     * @return array
     */
    public static function code_provider(): array {
        return [
            'letters and digits' => ['6aOdbLEuoC', true],
            'hyphens' => ['0123-4567-8901', true],
            'underscore' => ['A_b-9', true],
            'one character' => ['a', true],
            'longest' => [str_repeat('a', 40), true],
            'too long' => [str_repeat('a', 41), false],
            'empty' => ['', false],
            'space' => ['ab cd', false],
            'dot' => ['ab.cd', false],
            'slash' => ['ab/cd', false],
            'quote' => ["ab'cd", false],
            'tag' => ['<b>ab', false],
            'new line' => ["abc\n", false],
            'null byte' => ["ab\0c", false],
            'accent' => ['abcé', false],
            'wide digit' => ['１２３', false],
            'integer' => [123, false],
            'null' => [null, false],
            'array' => [['abc'], false],
        ];
    }

    /**
     * Only codes that the verification page could look up are valid.
     *
     * @param mixed $code
     * @param bool $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('code_provider')]
    public function test_is_valid_code(mixed $code, bool $expected): void {
        $this->assertSame($expected, certificate_issue_service::is_valid_code($code));
        if ($expected) {
            // What verify_certificate.php does with the code it is given.
            $this->assertSame($code, clean_param($code, PARAM_ALPHANUMEXT));
        }
    }

    /**
     * The longest valid code is the length of the field codes are stored in.
     */
    public function test_maximum_length_is_the_length_of_the_code_field(): void {
        global $DB;

        $this->assertSame(
            certificate_issue_service::CODE_MAX_LENGTH,
            (int)$DB->get_columns('customcert_issues')['code']->max_length
        );
    }

    /**
     * The generator of the activity is given the activity, user, time and its settings.
     */
    public function test_generator_is_given_its_context(): void {
        $customcert = $this->create_certificate('testgen', ['prefix' => 'ABC']);
        $user = $this->getDataGenerator()->create_user();

        $code = $this->service(static fn(): int => 1_700_000_000)->generate_code((int)$customcert->id, (int)$user->id);

        $this->assertSame('ABC-1', $code);
        $this->assertCount(1, testgen::$contexts);
        $context = testgen::$contexts[0];
        $this->assertInstanceOf(generator_context::class, $context);
        $this->assertSame((int)$customcert->id, (int)$context->customcert->id);
        $this->assertSame((int)$customcert->course, (int)$context->customcert->course);
        $this->assertSame((int)$user->id, (int)$context->user->id);
        $this->assertSame(1_700_000_000, $context->time);
        $this->assertFalse($context->preview);
        $this->assertSame(['prefix' => 'ABC'], $context->config);
    }

    /**
     * Settings that are not stored are the generator's defaults.
     */
    public function test_generator_is_given_default_settings_when_none_are_stored(): void {
        $this->assertSame('SEQ-1', $this->service()->generate_code((int)$this->create_certificate()->id));
        $this->assertSame(['prefix' => 'SEQ'], testgen::$contexts[0]->config);
        $this->assertNull(testgen::$contexts[0]->user);
    }

    /**
     * Stored settings that are not valid stop the issue, with nothing stored and no lock kept, and are not given to
     * the generator. The certificate can be issued once they are valid. A preview still works, with the defaults.
     */
    public function test_issuing_fails_cleanly_with_invalid_stored_settings(): void {
        global $DB;

        $customcert = $this->create_certificate('testgen', ['prefix' => 'not valid']);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);
        $locks = new recording_lock_factory();
        $service = $this->service(issuelocks: $locks);

        // Only null is no settings. An empty string is not JSON, and a list is not an object of settings.
        $invalid = ['{"prefix":"not valid"}', 'not json', '', '  ', '[]', '[1,2]', '[{"prefix":"A"}]', '"text"'];
        foreach ($invalid as $config) {
            $DB->set_field('customcert', 'codegeneratorconfig', $config, ['id' => $customcert->id]);
            try {
                $service->issue_certificate((int)$customcert->id, (int)$user->id);
                $this->fail('An exception was expected for ' . $config);
            } catch (moodle_exception $e) {
                $this->assertSame('errorinvalidgeneratorconfig', $e->errorcode);
                $this->assertStringContainsString('testgen', $e->getMessage());
                $this->assertStringContainsString((string)$customcert->id, $e->getMessage());
                $this->assertStringNotContainsString('prefix', $e->getMessage());
            }
            $this->assertSame(0, $DB->count_records('customcert_issues'), $config);
            $this->assertSame([], $locks->held);
            $this->assertSame($locks->acquired, $locks->released);
            $this->assertSame([], testgen::$contexts, $config);

            // A preview, and a generator that is asked for a sample, use the defaults.
            $this->assertSame('SEQ-1', $service->generate_preview_code((int)$customcert->id));
            $this->assertSame(['prefix' => 'SEQ'], end(testgen::$contexts)->config);
            testgen::reset();
        }

        $DB->set_field('customcert', 'codegeneratorconfig', '{"prefix":"FIXED"}', ['id' => $customcert->id]);
        $issueid = $service->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame('FIXED-1', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
        $this->assertSame([], $locks->held);
    }

    /**
     * Settings that are not stored are not a problem: the defaults of the generator are used, even when the
     * activity is issued to.
     */
    public function test_absent_stored_settings_give_the_defaults_when_issuing(): void {
        global $DB;

        $customcert = $this->create_certificate();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);

        // An empty object is valid settings, and is all defaults.
        foreach ([null, '{}'] as $config) {
            $DB->set_field('customcert', 'codegeneratorconfig', $config, ['id' => $customcert->id]);
            $DB->delete_records('customcert_issues');
            $issueid = $this->service()->issue_certificate((int)$customcert->id, (int)$user->id);

            $this->assertStringStartsWith('SEQ-', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
            $this->assertSame(['prefix' => 'SEQ'], end(testgen::$contexts)->config);
        }
    }

    /**
     * A candidate that is not a valid code, or a generator that fails, is discarded and another is requested.
     */
    public function test_invalid_candidates_are_discarded(): void {
        $candidates = ['', 'has space', str_repeat('x', 41), 'dot.dot', 123, 'GOOD-1'];
        testgen::$callback = static function () use (&$candidates) {
            $next = array_shift($candidates);
            if ($next === 123) {
                throw new \RuntimeException('Broken');
            }

            return $next;
        };

        $code = $this->service()->generate_code((int)$this->create_certificate()->id);

        $this->assertSame('GOOD-1', $code);
        $this->assertCount(6, testgen::$contexts);
        $this->assertDebuggingCalledCount(5);
    }

    /**
     * A generator that returns something other than a string is discarded, not trusted.
     */
    public function test_generator_returning_a_non_string_fails_cleanly(): void {
        testgen::$callback = static fn() => ['not', 'a', 'string'];

        try {
            $this->service()->generate_code((int)$this->create_certificate()->id);
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorgeneratingcode', $e->errorcode);
        }
        $this->assertCount(10, testgen::$contexts);
        $this->assertDebuggingCalledCount(10);
    }

    /**
     * Issuing fails cleanly after a bounded number of attempts, and stores nothing, when no candidate is valid.
     */
    public function test_issuing_fails_after_ten_invalid_candidates(): void {
        global $DB;

        testgen::$callback = static fn(): string => str_repeat('x', 41);
        $customcert = $this->create_certificate();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);

        try {
            $this->service()->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorgeneratingcode', $e->errorcode);
        }

        $this->assertCount(10, testgen::$contexts);
        $this->assertSame(0, $DB->count_records('customcert_issues'));
        $this->assertDebuggingCalledCount(10);
    }

    /**
     * A code that is already used is discarded, and the search for an unused one is bounded.
     */
    public function test_codes_in_use_are_discarded(): void {
        global $DB;

        $customcert = $this->create_certificate();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('customcert_issues', (object)[
            'customcertid' => $customcert->id, 'userid' => $user->id, 'code' => 'USED', 'timecreated' => time(),
        ]);

        $candidates = ['USED', 'USED', 'FRESH'];
        testgen::$callback = static function () use (&$candidates): string {
            return array_shift($candidates);
        };
        $this->assertSame('FRESH', $this->service()->generate_code((int)$customcert->id));
        $this->assertCount(3, testgen::$contexts);

        testgen::reset();
        testgen::$callback = static fn(): string => 'USED';
        try {
            $this->service()->generate_code((int)$customcert->id);
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorgeneratingcode', $e->errorcode);
        }
        $this->assertCount(10, testgen::$contexts);
    }

    /**
     * Create an activity that uses the test generator, and a user to issue it to.
     *
     * @return array{0: stdClass, 1: stdClass} The activity and the user.
     */
    private function create_certificate_and_user(): array {
        $customcert = $this->create_certificate();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);

        return [$customcert, $user];
    }

    /**
     * The generator runs outside the lock, which is held only to check the code and store the issue.
     */
    public function test_code_is_allocated_and_stored_under_a_lock(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $locks = new recording_lock_factory();
        $heldwhilegenerating = [];
        testgen::$callback = static function () use ($locks, &$heldwhilegenerating): string {
            $heldwhilegenerating[] = $locks->held;
            return 'LOCKED';
        };

        $issueid = $this->service(null, $locks)->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame([[]], $heldwhilegenerating);
        $this->assertSame(['allocation'], $locks->acquired);
        $this->assertSame(['allocation'], $locks->released);
        $this->assertSame([], $locks->held);
        $this->assertSame('LOCKED', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
    }

    /**
     * A code stored by another request before this one got the lock is seen by the check that a code is unused.
     */
    public function test_code_stored_by_a_request_that_held_the_lock_first_is_not_reused(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $other = $this->getDataGenerator()->create_user();
        $locks = new recording_lock_factory();
        // The other request stored an issue with the code this one is about to use, before this one got the lock.
        $locks->afteracquire = function () use ($customcert, $other, &$locks): void {
            global $DB;
            if (count($locks->acquired) > 1) {
                return;
            }
            $DB->insert_record('customcert_issues', (object)[
                'customcertid' => $customcert->id, 'userid' => $other->id, 'code' => 'RACE', 'timecreated' => 1,
            ]);
        };
        $candidates = ['RACE', 'AFTERRACE'];
        testgen::$callback = static function () use (&$candidates): string {
            return array_shift($candidates);
        };

        $issueid = $this->service(null, $locks)->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame('AFTERRACE', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
        $this->assertSame(2, $DB->count_records('customcert_issues'));
        $this->assertSame(1, $DB->count_records('customcert_issues', ['code' => 'RACE']));
        // The lock was taken and released for each candidate that was checked.
        $this->assertSame(['allocation', 'allocation'], $locks->acquired);
        $this->assertSame(['allocation', 'allocation'], $locks->released);
    }

    /**
     * A request that was slow after getting the lock does not store its code, as the lock may have expired and
     * another request may have been given it. Another candidate is tried, and nothing is stored if all are slow.
     */
    public function test_code_is_not_stored_when_the_lock_was_held_too_long(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $locks = new recording_lock_factory();
        $slow = 1;
        // The clock is read when the lock is acquired and again when the code has been checked, in that order.
        $now = 1000.0;
        $reads = 0;
        $clock = static function () use (&$now, &$reads, &$slow): float {
            if ($reads++ % 2 === 1 && $slow-- > 0) {
                // The request stalled for longer than half of the lifetime of the lock.
                $now += 100.0;
            }
            return $now;
        };
        $candidates = ['TOOSLOW', 'INTIME'];
        testgen::$callback = static function () use (&$candidates): string {
            return array_shift($candidates);
        };
        $service = $this->service(null, $locks, $clock);

        $issueid = $service->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame('INTIME', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
        $this->assertSame(0, $DB->count_records('customcert_issues', ['code' => 'TOOSLOW']));
        $this->assertSame(['allocation', 'allocation'], $locks->released);
        $this->assertDebuggingCalled();

        // When every attempt is slow, no issue is stored.
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $customcert->course);
        $slow = 100;
        testgen::reset();
        try {
            $service->issue_certificate((int)$customcert->id, (int)$other->id);
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorgeneratingcode', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('customcert_issues', ['userid' => $other->id]));
        $this->assertSame([], $locks->held);
        $this->assertDebuggingCalledCount(10);
    }

    /**
     * The lifetime of a lock can start before it is acquired, so time spent acquiring it counts: a code is not stored
     * when it was taken for more than half of the lifetime, and another is used.
     */
    public function test_time_spent_acquiring_the_lock_counts_against_its_lifetime(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $locks = new recording_lock_factory();
        $now = 1000.0;
        $slow = true;
        $locks->afteracquire = static function () use (&$now, &$slow): void {
            if ($slow) {
                $slow = false;
                // Acquiring took longer than half of the lifetime of the lock.
                $now += 100.0;
            }
        };
        $candidates = ['TOOSLOW', 'INTIME'];
        testgen::$callback = static function () use (&$candidates): string {
            return array_shift($candidates);
        };

        $clock = static function () use (&$now): float {
            return $now;
        };
        $issueid = $this->service(null, $locks, $clock)
            ->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame('INTIME', $DB->get_field('customcert_issues', 'code', ['id' => $issueid]));
        $this->assertSame(0, $DB->count_records('customcert_issues', ['code' => 'TOOSLOW']));
        $this->assertSame([], $locks->held);
        $this->assertDebuggingCalled();
    }

    /**
     * generate_code() is for issuing: it gives an unused code as an issue does and advances a counter, and previews
     * use generate_preview_code(), which does not.
     */
    public function test_generate_code_issues_and_generate_preview_code_does_not(): void {
        $customcert = $this->create_certificate();
        $service = $this->service();

        $this->assertSame('SEQ-1', $service->generate_preview_code((int)$customcert->id));
        $this->assertSame('SEQ-1', $service->generate_preview_code((int)$customcert->id));
        $this->assertSame(0, testgen::$counter);
        foreach (testgen::$contexts as $context) {
            $this->assertTrue($context->preview);
        }

        $this->assertSame('SEQ-1', $service->generate_code((int)$customcert->id));
        $this->assertSame(1, testgen::$counter);
        $this->assertFalse(end(testgen::$contexts)->preview);
        $this->assertSame('SEQ-2', $service->generate_preview_code((int)$customcert->id));
        $this->assertSame('SEQ-2', $service->generate_code((int)$customcert->id));
    }

    /**
     * An issue stored inside a database transaction is not visible to other requests until it is committed, so
     * issuing fails loudly, before any lock is taken or anything is generated or stored. The transaction that the
     * tests run in on some databases is not one.
     */
    public function test_issuing_inside_a_transaction_is_refused(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $locks = new recording_lock_factory();
        $service = $this->service(issuelocks: $locks);

        // Issuing inside the transaction of the tests, when there is one, is allowed.
        $service->issue_certificate((int)$customcert->id, (int)$user->id);
        $DB->delete_records('customcert_issues');
        $locks->acquired = [];
        testgen::reset();

        $this->preventResetByRollback();
        $transaction = $DB->start_delegated_transaction();
        try {
            $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('An exception was expected.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('transaction', $e->getMessage());
        }
        $transaction->allow_commit();

        $this->assertSame([], $locks->acquired);
        $this->assertSame([], testgen::$contexts);
        $this->assertSame(0, $DB->count_records('customcert_issues'));

        // Once the transaction is over, it can be issued.
        $service->issue_certificate((int)$customcert->id, (int)$user->id);
        $this->assertSame(1, $DB->count_records('customcert_issues'));
    }

    /**
     * A transaction that a test starts inside the one that the tests run in is refused, as is one that is started by
     * a method that only has the name of the method of the tests. On databases that do not run tests in a
     * transaction it is the only one.
     */
    public function test_transactions_that_are_not_the_test_transaction_are_refused(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $service = $this->service();

        $transaction = $DB->start_delegated_transaction();
        try {
            $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('An exception was expected.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('transaction', $e->getMessage());
        }
        $transaction->allow_commit();

        $this->preventResetByRollback();
        $lookalike = new class {
            /**
             * Starts a transaction from a method with the name of the one of the tests.
             *
             * @return \moodle_transaction
             */
            public function setup_test_environment(): \moodle_transaction {
                global $DB;
                return $DB->start_delegated_transaction();
            }
        };
        $transaction = $lookalike->setup_test_environment();
        try {
            $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('An exception was expected.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('transaction', $e->getMessage());
        }
        $transaction->allow_commit();

        $this->assertSame(0, $DB->count_records('customcert_issues'));
    }

    /**
     * Nothing is generated or stored when the lock cannot be acquired in time.
     */
    public function test_issuing_fails_cleanly_when_the_code_lock_times_out(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $locks = new recording_lock_factory();
        $locks->timeout = true;

        try {
            $this->service(null, $locks)->issue_certificate((int)$customcert->id, (int)$user->id);
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorlockingissue', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records('customcert_issues'));
    }

    /**
     * The time of issue is read once, and is the time the generator is given on every attempt and the time stored.
     */
    public function test_time_of_issue_is_the_same_for_every_attempt_and_the_issue(): void {
        global $DB;

        [$customcert, $user] = $this->create_certificate_and_user();
        $reads = 0;
        $candidates = ['bad one', '', 'GOOD'];
        testgen::$callback = static function () use (&$candidates): string {
            return array_shift($candidates);
        };

        $issueid = $this->service(function () use (&$reads): int {
            return 1_700_000_000 + ++$reads;
        })->issue_certificate((int)$customcert->id, (int)$user->id);

        $this->assertSame(1, $reads);
        $this->assertCount(3, testgen::$contexts);
        foreach (testgen::$contexts as $context) {
            $this->assertSame(1_700_000_001, $context->time);
        }
        $this->assertSame(1_700_000_001, (int)$DB->get_field('customcert_issues', 'timecreated', ['id' => $issueid]));
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * A sample is marked as a preview, is not checked for use, and consumes nothing of a stateful generator.
     */
    public function test_preview_has_no_side_effects(): void {
        global $DB;

        $customcert = $this->create_certificate();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);
        $service = $this->service();

        $this->assertSame('SEQ-1', $service->generate_code((int)$customcert->id));
        $this->assertSame(1, testgen::$counter);

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('SEQ-2', $service->generate_preview_code((int)$customcert->id, $user));
        }
        $this->assertSame(1, testgen::$counter);
        $this->assertCount(4, testgen::$contexts);
        $this->assertTrue(testgen::$contexts[1]->preview);
        $this->assertSame((int)$user->id, (int)testgen::$contexts[1]->user->id);

        // The next real code carries on where the last real one was.
        $this->assertSame('SEQ-2', $service->generate_code((int)$customcert->id));
        $this->assertSame(0, $DB->count_records('customcert_issues'));
    }

    /**
     * A preview does not fail, and uses a random sample, when its generator does.
     */
    public function test_preview_falls_back_to_a_sample_when_the_generator_fails(): void {
        $customcert = $this->create_certificate();
        $service = $this->service();

        testgen::$callback = static function (): string {
            throw new \RuntimeException('Broken');
        };
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $service->generate_preview_code((int)$customcert->id));
        testgen::$callback = static fn(): string => 'not valid!';
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $service->generate_preview_code((int)$customcert->id));
        $this->assertDebuggingCalledCount(2);

        // No generator is installed.
        $none = new certificate_issue_service($GLOBALS['DB'], null, null, new code_generator_registry(static fn(): array => []));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}$/', $none->generate_preview_code());
    }

    /**
     * Issuing fails cleanly when no generator is installed.
     */
    public function test_generate_code_without_any_generator_fails_cleanly(): void {
        $none = new certificate_issue_service($GLOBALS['DB'], null, null, new code_generator_registry(static fn(): array => []));

        try {
            $none->generate_code();
            $this->fail('An exception was expected.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorcodegeneratorunavailable', $e->errorcode);
        }
    }

    /**
     * An activity whose generator is no longer installed uses the site default, and keeps its selection.
     */
    public function test_activity_with_missing_generator_uses_the_site_default(): void {
        global $DB;

        set_config('codegenerator', 'digitshyphens', 'customcert');
        $customcert = $this->create_certificate('uninstalled', ['prefix' => 'X']);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $customcert->course);

        $service = $this->service();
        $issueid = $service->issue_certificate((int)$customcert->id, (int)$user->id);

        // The fallback is logged, once for the service, so that it is not missed and does not flood the log.
        $this->assertDebuggingCalled(
            "The code generator 'uninstalled' of a certificate is not installed, so 'digitshyphens' is used instead."
        );
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $customcert->course);
        $service->issue_certificate((int)$customcert->id, (int)$other->id);
        $this->assertDebuggingNotCalled();
        $code = $DB->get_field('customcert_issues', 'code', ['id' => $issueid]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{4}-\d{4}$/', $code);
        $this->assertSame('uninstalled', $DB->get_field('customcert', 'codegenerator', ['id' => $customcert->id]));
        $this->assertSame('{"prefix":"X"}', $DB->get_field('customcert', 'codegeneratorconfig', ['id' => $customcert->id]));
    }

    /**
     * The settings of an activity whose generator is missing are not given to the generator that replaces it.
     */
    public function test_settings_of_a_missing_generator_are_not_used_by_the_replacement(): void {
        set_config('codegenerator', 'prefixsuffix', 'customcert');
        set_config('prefix', 'SITE', 'customcertcode_prefixsuffix');
        $customcert = $this->create_certificate('uninstalled', ['prefix' => 'OLD', 'suffix' => '', 'length' => 7]);

        $code = $this->service()->generate_code((int)$customcert->id);

        $this->assertMatchesRegularExpression('/^SITE[A-Za-z0-9]{10}$/', $code);
        $this->assertDebuggingCalled();
    }

    /**
     * Two issues are given consecutive numbers by a sequential generator, and a stored code is never changed.
     */
    public function test_sequential_generator_issues_consecutive_codes(): void {
        global $DB;

        $customcert = $this->create_certificate('testgen', ['prefix' => 'N']);
        $service = $this->service();
        $codes = [];
        for ($i = 0; $i < 3; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $customcert->course);
            $issueid = $service->issue_certificate((int)$customcert->id, (int)$user->id);
            $codes[] = $DB->get_field('customcert_issues', 'code', ['id' => $issueid]);
            $service->generate_preview_code((int)$customcert->id, $user);
        }

        $this->assertSame(['N-1', 'N-2', 'N-3'], $codes);
    }

    /**
     * The generators shipped with this plugin issue codes that can be verified.
     */
    public function test_bundled_generators_issue_valid_codes(): void {
        $service = certificate_issue_service::create();
        foreach (code_generator_registry::BUNDLED as $name) {
            $customcert = $this->create_certificate($name);
            for ($i = 0; $i < 5; $i++) {
                $code = $service->generate_code((int)$customcert->id);
                $this->assertTrue(certificate_issue_service::is_valid_code($code), $name);
            }
        }
    }
}
