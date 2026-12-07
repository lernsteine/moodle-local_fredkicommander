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

namespace local_fredkicommander\privacy;

use core_privacy\local\metadata\collection;

/**
 * Privacy provider tests.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Metadata describes the log table and the external FredKI® service.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('local_fredkicommander'));
        $this->assertCount(6, $collection->get_collection());
    }

    /**
     * Log entries of a user can be found and deleted.
     */
    public function test_delete_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = \context_system::instance();
        $DB->insert_record('local_fredkicommander_log', (object)['userid' => $user->id, 'contextid' => $context->id,
            'tool' => 'set_setting', 'args' => '{}', 'summary' => 'Test', 'status' => 'done', 'timecreated' => time()]);
        $DB->insert_record('local_fredkicommander_conv', (object)['userid' => $user->id, 'contextid' => $context->id,
            'title' => 'Test', 'data' => '{"entries":[]}', 'timecreated' => time(), 'timemodified' => time()]);
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(1, $contextlist);
        provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $user,
            'local_fredkicommander',
            [$context->id]
        ));
        $this->assertFalse($DB->record_exists('local_fredkicommander_log', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_fredkicommander_conv', ['userid' => $user->id]));
    }
}
