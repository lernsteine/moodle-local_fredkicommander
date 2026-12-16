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
     * Without an address nothing is read; "/chat/completions" is added to the address.
     */
    public function test_endpoint(): void {
        $this->resetAfterTest();
        $this->assertFalse(vision::enabled());
        $this->assertSame('', vision::describe_attached());
        set_config('visionendpoint', 'https://gpu.example.com/v1/', 'local_fredkicommander');
        $this->assertTrue(vision::enabled());
        $this->assertSame('https://gpu.example.com/v1/chat/completions', vision::endpoint());
        set_config('visionendpoint', 'https://gpu.example.com/v1/chat/completions', 'local_fredkicommander');
        $this->assertSame('https://gpu.example.com/v1/chat/completions', vision::endpoint());
        // Only a server address: OpenAI-compatible servers answer under /v1.
        set_config('visionendpoint', 'http://llm.example.com:22868', 'local_fredkicommander');
        $this->assertSame('http://llm.example.com:22868/v1/chat/completions', vision::endpoint());
        set_config('visionendpoint', 'http://llm.example.com:22868/', 'local_fredkicommander');
        $this->assertSame('http://llm.example.com:22868/v1/chat/completions', vision::endpoint());
        // An image agent in FredKI® needs the FredKI® connection.
        set_config('visionendpoint', '', 'local_fredkicommander');
        set_config('visionagent', 'Fred Frei Bild', 'local_fredkicommander');
        $this->assertFalse(vision::enabled());
    }
}
