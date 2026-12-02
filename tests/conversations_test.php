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
 * Tests of the chat history (Chronik).
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\conversations
 * @covers     \local_fredkicommander\external\history
 */
final class conversations_test extends \advanced_testcase {
    /**
     * Saving, listing, loading and deleting; other users cannot see a conversation.
     */
    public function test_history(): void {
        global $CFG;
        require_once($CFG->dirroot . '/webservice/tests/helpers.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $syscontext = \context_system::instance();
        $data = json_encode(['entries' => [['t' => 'user', 'text' => 'Erlaube Kommentare im Glossar'],
            ['t' => 'assistant', 'text' => 'Erledigt.']], 'history' => []]);

        $result = external\history::execute('save', $syscontext->id, 0, $data);
        $id = $result['id'];
        $this->assertGreaterThan(0, $id);
        $this->assertEquals($id, external\history::execute('save', $syscontext->id, $id, $data)['id']);

        $list = external\history::execute('list', $syscontext->id)['conversations'];
        $this->assertCount(1, $list);
        $this->assertEquals('Erlaube Kommentare im Glossar', $list[0]['title']);
        $this->assertEquals($data, external\history::execute('get', $syscontext->id, $id)['data']);

        // Invalid data is refused.
        try {
            external\history::execute('save', $syscontext->id, 0, 'no json');
            $this->fail('Invalid data must be refused');
        } catch (\moodle_exception $e) {
            $this->assertEquals('invalidarg', $e->errorcode);
        }

        // Another manager cannot read or delete it.
        $other = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/fredkicommander:use', CAP_ALLOW, $role, $syscontext->id);
        role_assign($role, $other->id, $syscontext->id);
        $this->setUser($other);
        $this->assertCount(0, external\history::execute('list', $syscontext->id)['conversations']);
        try {
            external\history::execute('get', $syscontext->id, $id);
            $this->fail('Other users must not read the conversation');
        } catch (\dml_missing_record_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->setAdminUser();
        external\history::execute('delete', $syscontext->id, $id);
        $this->assertCount(0, external\history::execute('list', $syscontext->id)['conversations']);
    }

    /**
     * Only the newest conversations are kept.
     */
    public function test_prune(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $contextid = \context_system::instance()->id;
        $data = json_encode(['entries' => [['t' => 'user', 'text' => 'x']]]);
        for ($i = 0; $i < conversations::KEEP + 3; $i++) {
            conversations::save(0, $contextid, $data);
        }
        $this->assertEquals(conversations::KEEP, $DB->count_records('local_fredkicommander_conv'));
    }
}
