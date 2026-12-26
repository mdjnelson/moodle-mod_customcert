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
 * Minimal restore task fixture for tests.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_customcert\tests\fixtures;

use mod_customcert\service\element_factory;
use restore_customcert_activity_task;

/**
 * A lightweight restore task double with overridden getters and an in-memory mapping store.
 *
 * Avoids touching restore_dbops/temp tables during unit tests.
 */
final class minimal_restore_task extends restore_customcert_activity_task {
    /** @var string */
    private string $rid;

    /** @var int */
    private int $cid;

    /** @var int */
    private int $aid;

    /** @var array<string,array<int,int>> In-memory mapping store. */
    private array $map = [];

    /** @var array{samesite: bool, oldcourseid: int}|null Where the backup came from, if not the default. */
    private ?array $origin = null;

    /** @var element_factory|null Injected factory override, used to simulate an installed third-party element. */
    private ?element_factory $injectedfactory = null;

    /**
     * Constructor.
     *
     * @param string $rid Restore id.
     * @param int $cid Course id.
     * @param int $aid Activity id.
     */
    public function __construct(string $rid, int $cid, int $aid = 0) {
        $this->rid = $rid;
        $this->cid = $cid;
        $this->aid = $aid;
    }

    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
    }

    #[\Override]
    public static function define_decode_contents() {
    }

    #[\Override]
    public static function define_decode_rules() {
    }

    #[\Override]
    public static function define_restore_log_rules() {
    }

    #[\Override]
    public function get_activityid() {
        return $this->aid;
    }

    #[\Override]
    public function get_restoreid() {
        return $this->rid;
    }

    #[\Override]
    public function get_courseid() {
        return $this->cid;
    }

    /**
     * Set a mapping without touching restore_dbops/temp tables.
     *
     * @param string $itemname Mapping item name (e.g., 'course_module', 'grade_item').
     * @param int $oldid Source id in backup.
     * @param int $newid Target id in site.
     * @return void
     */
    public function set_mapping(string $itemname, int $oldid, int $newid): void {
        if (!isset($this->map[$itemname])) {
            $this->map[$itemname] = [];
        }
        $this->map[$itemname][$oldid] = $newid;
    }

    /**
     * Override to avoid restore_dbops. Return mapped id or false if not found.
     *
     * @param string $itemname
     * @param int $oldid
     * @param bool $ifnotfound
     * @return int|false
     */
    #[\Override]
    public function get_mappingid($itemname, $oldid, $ifnotfound = false) {
        return $this->map[$itemname][$oldid] ?? false;
    }

    /**
     * Set where the backup came from. By default it is the same site and course the restore is into.
     *
     * @param bool $samesite Whether the backup is from this site.
     * @param int $oldcourseid The course the backup is from.
     * @return void
     */
    public function set_origin(bool $samesite, int $oldcourseid): void {
        $this->origin = ['samesite' => $samesite, 'oldcourseid' => $oldcourseid];
    }

    #[\Override]
    public function get_info() {
        $samesite = $this->origin['samesite'] ?? true;
        return (object)[
            'original_site_identifier_hash' => $samesite ? md5(get_site_identifier()) : 'another site',
            'original_course_id' => $this->origin['oldcourseid'] ?? $this->cid,
        ];
    }

    #[\Override]
    public function get_old_courseid() {
        return $this->get_info()->original_course_id;
    }

    /**
     * Inject an element factory, so tests can simulate a third-party element being installed
     * on the restore target without relying on real plugin discovery.
     *
     * @param element_factory $factory
     * @return void
     */
    public function set_element_factory(element_factory $factory): void {
        $this->injectedfactory = $factory;
    }

    #[\Override]
    protected function get_element_factory(): element_factory {
        return $this->injectedfactory ?? parent::get_element_factory();
    }
}
