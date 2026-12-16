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

namespace local_fredkicommander;

/**
 * Tests of the image understanding settings.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\vision
 */
final class vision_test extends \advanced_testcase {
    /**
     * Images are read only by an image agent in FredKI®, which needs the FredKI® connection and FredKI® Chat.
     */
    public function test_enabled(): void {
        $this->resetAfterTest();
        $this->assertFalse(vision::enabled());
        $this->assertSame('', vision::describe_attached());
        // An image agent alone is not enough without the FredKI® connection.
        set_config('visionagent', 'FredKI Bildleser', 'local_fredkicommander');
        $this->assertFalse(vision::enabled());
        $this->assertSame('', vision::describe_attached());
    }
}
