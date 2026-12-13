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

namespace mod_customcert\tests\fixtures;

use Closure;
use core\lock\lock;
use core\lock\lock_factory;

/**
 * Lock factory that records the locks taken, and can simulate another request racing for a lock.
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recording_lock_factory implements lock_factory {
    /** @var string[] Resources whose lock was acquired. */
    public array $acquired = [];

    /** @var string[] Resources whose lock was released. */
    public array $released = [];

    /** @var bool Whether acquiring a lock times out. */
    public bool $timeout = false;

    /** @var string[] Resources currently locked. */
    public array $held = [];

    /** @var bool Whether trying to lock a resource that is already held throws, as a request that would have to wait. */
    public bool $failifheld = false;

    /** @var Closure|null Called with the resource right after a lock is acquired, to simulate a competing request. */
    public ?Closure $afteracquire = null;

    /**
     * Constructor.
     *
     * @param string $type
     */
    public function __construct($type = 'mod_customcert_test') {
    }

    /**
     * Whether the factory supports timeouts.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether locks are released automatically.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return false;
    }

    /**
     * Whether the factory is available.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Acquire a lock.
     *
     * @param string $resource
     * @param int $timeout
     * @param int $maxlifetime
     * @return lock|false
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        if ($this->timeout) {
            return false;
        }

        if ($this->failifheld && in_array($resource, $this->held, true)) {
            throw new \LogicException("Would wait for the held lock $resource");
        }

        $this->acquired[] = $resource;
        $this->held[] = $resource;
        if ($this->afteracquire) {
            ($this->afteracquire)($resource);
        }

        return new lock($resource, $this);
    }

    /**
     * Release a lock.
     *
     * @param lock $lock
     * @return bool
     */
    public function release_lock(lock $lock) {
        $this->released[] = $lock->get_key();
        $this->held = array_values(array_diff($this->held, [$lock->get_key()]));

        return true;
    }
}
