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

namespace mod_flexbook\tests\fixtures;

use core\lock\lock;
use core\lock\lock_factory;

/**
 * A lock factory that grants every lock and remembers what was asked of it.
 *
 * The budget a caller is willing to wait is invisible from outside: a lock that is free arrives at
 * once whatever the timeout, and one that is held cannot be produced by a single-threaded test. So
 * the only way to prove which key a writer serialises on, and for how long it will wait, is to
 * record the arguments, which is what this does. Locks are still granted and must still be
 * released, so the code under test runs to completion exactly as it would in production.
 *
 * Point $CFG->lock_factory at this class name, call reset(), exercise the path, then read requests().
 *
 * Keeps supports_recursion() and extend_lock() for the reason unavailable_lock_factory gives.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recording_lock_factory implements lock_factory {
    /** @var array Every get_lock() call, in order, as ['resource' => string, 'timeout' => int]. */
    protected static $requests = [];

    /**
     * Build the factory.
     *
     * @param string $type The prefix core passes for the lock namespace.
     */
    public function __construct($type) {
        // The type is irrelevant: every key is granted.
    }

    /**
     * Forget everything recorded so far.
     *
     * Core builds a fresh factory per get_lock_factory() call, so the log has to live on the class
     * rather than the instance, and a test that does not clear it first would read another test's
     * calls.
     *
     * @return void
     */
    public static function reset() {
        self::$requests = [];
    }

    /**
     * Every lock that was asked for, in the order it was asked for.
     *
     * @return array List of ['resource' => string, 'timeout' => int].
     */
    public static function requests() {
        return self::$requests;
    }

    /**
     * The timeouts asked for the given lock key, in order.
     *
     * @param string $resource The lock key, as the writer under test builds it.
     * @return array The timeout of each request for that key.
     */
    public static function timeouts_for($resource) {
        $found = [];
        foreach (self::$requests as $request) {
            if ($request['resource'] === $resource) {
                $found[] = $request['timeout'];
            }
        }
        return $found;
    }

    /**
     * This factory is usable in any environment.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Timeouts are recorded rather than honoured, because nothing here ever waits.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Nothing is held, so nothing needs auto-releasing.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return false;
    }

    /**
     * Declared by the lock_factory interface on Moodle 4.01 and 4.02 only.
     *
     * @return bool
     */
    public function supports_recursion() {
        return false;
    }

    /**
     * Declared by the lock_factory interface on Moodle 4.01 and 4.02 only.
     *
     * @param lock $lock The lock to extend.
     * @param int $maxlifetime Seconds to extend it by, ignored.
     * @return bool Always true: nothing expires here.
     */
    public function extend_lock(lock $lock, $maxlifetime = 86400) {
        return true;
    }

    /**
     * Record the request and grant it.
     *
     * @param string $resource The lock key.
     * @param int $timeout Seconds the caller is willing to wait. This is what the test is after.
     * @param int $maxlifetime Seconds the lock may live, ignored.
     * @return lock Always a lock.
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        self::$requests[] = [
            'resource' => $resource,
            'timeout' => $timeout,
        ];
        return new lock($resource, $this);
    }

    /**
     * Release a lock. Nothing was held, so there is nothing to undo.
     *
     * @param lock $lock The lock to release.
     * @return bool
     */
    public function release_lock(lock $lock) {
        return true;
    }
}
