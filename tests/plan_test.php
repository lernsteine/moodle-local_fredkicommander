<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_fredkicommander;

/**
 * Tests for plans with references to earlier steps.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\plan
 */
final class plan_test extends \basic_testcase {

    /**
     * References like "$1.id" are recognised and masked.
     */
    public function test_placeholders(): void {
        $args = ['courseid' => '$1.id', 'role' => 'student'];
        $this->assertTrue(plan::has_placeholders($args));
        $this->assertFalse(plan::has_placeholders(['courseid' => 5]));
        $masked = plan::mask_placeholders($args);
        $this->assertSame('1', $masked['courseid']);
        $this->assertSame('student', $masked['role']);
    }
}
