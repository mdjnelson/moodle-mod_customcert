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

declare(strict_types=1);

namespace mod_customcert\tests\fixtures;

/**
 * Mimics installed language packs without requiring real packs (or network access) in CI.
 *
 * Test classes using this trait must call remove_fake_language_packs() from tearDown().
 *
 * @package    mod_customcert
 * @category   test
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait fake_language_packs {
    /** @var string[] Fake language pack directories created by the test. */
    private array $fakelangdirs = [];

    /**
     * Create minimal language packs so the codes appear as installed translations.
     *
     * @param string[] $codes
     */
    private function install_fake_languages(array $codes): void {
        global $CFG;

        foreach ($codes as $code) {
            $dir = $CFG->dataroot . '/lang/' . $code;
            if (is_dir($dir)) {
                continue;
            }
            mkdir($dir, 0777, true);
            file_put_contents(
                $dir . '/langconfig.php',
                "<?php\n\$string['thislanguage'] = '" . $code . "';\n\$string['parentlanguage'] = '';\n"
            );
            $this->fakelangdirs[] = $dir;
        }
        get_string_manager()->reset_caches(true);
    }

    /**
     * Remove the fake language packs created by install_fake_languages().
     */
    private function remove_fake_language_packs(): void {
        foreach ($this->fakelangdirs as $dir) {
            @unlink($dir . '/langconfig.php');
            @rmdir($dir);
        }
        $this->fakelangdirs = [];
        get_string_manager()->reset_caches(true);
    }
}
