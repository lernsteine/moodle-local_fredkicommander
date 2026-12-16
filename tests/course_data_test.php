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

use local_fredkicommander\fredki\api;
use local_fredkicommander\fredki\course_data;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/fake_fredki.php');

/**
 * Tests of the transfer of course contents with the activity "FredKI® course data" (if installed).
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\fredki\course_data
 * @covers     \local_fredkicommander\tool\fredki_course_data
 * @covers     \local_fredkicommander\tool\course_data_sync
 * @covers     \local_fredkicommander\tool\course_data_status
 */
final class course_data_test extends \advanced_testcase {
    /**
     * Service account, fake FredKI® and the same FredKI® address for the course data activity.
     */
    protected function setUp(): void {
        parent::setUp();
        if (!course_data::installed()) {
            $this->markTestSkipped('mod_fredkicourseimport is not installed.');
        }
        $this->resetAfterTest();
        set_config('fredkiurl', 'https://fredki.test', 'local_fredkicommander');
        set_config('fredkiuser', 'svc', 'local_fredkicommander');
        set_config('fredkipassword', 'pw', 'local_fredkicommander');
        set_config('fredkifolder', 'Kunde A', 'local_fredkicommander');
        set_config('baseurl', 'https://fredki.test', 'mod_fredkicourseimport');
        api::$transport = new fake_fredki();
        api::reset();
    }

    /**
     * Forgets the fake.
     */
    protected function tearDown(): void {
        api::$transport = null;
        api::reset();
        parent::tearDown();
    }

    /**
     * An administrator gives a course its knowledge base; the trainer may then only start the transfer.
     */
    public function test_admin_sets_up_trainer_transfers(): void {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $system = \context_system::instance();

        $tool = registry::get($system, 'fredki_course_data', 'fredki');
        $out = $tool->run($tool->clean_args(['courseid' => $course->id, 'knowledgeid' => 'k2']));
        $cm = get_coursemodule_from_id('fredkicourseimport', $out['result']['cmid'], $course->id, false, MUST_EXIST);
        $record = $DB->get_record('fredkicourseimport', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame('k2', $record->knowledgeid);
        $this->assertEquals(0, $cm->visible);
        // The login of the service account belongs to the main administrator, never to the trainer.
        $this->assertEquals(get_admin()->id, $record->authorizedbyuserid);
        $this->assertFalse($DB->record_exists('fredkicourseimport_auth', ['userid' => $teacher->id]));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks('\\local_fredkicommander\\task\\sync_course_data'));

        // The trainer: no FredKI® chat, but the transfer in the course chat.
        $this->setUser($teacher);
        $coursecontext = \context_course::instance($course->id);
        $this->assertArrayNotHasKey('fredki_course_data', registry::available($system, 'fredki'));
        $tools = registry::available($coursecontext);
        $this->assertArrayHasKey('course_data_sync', $tools);
        $status = $tools['course_data_status']->run(['courseid' => $course->id])['result'];
        $this->assertSame('k2', $status['course_data_activities'][0]['knowledgeid']);
        $this->assertSame([], $status['course_data_activities'][0]['transferred_documents']);

        // Only documents transferred successfully are listed.
        $files = ['b-handbuch.pdf' => 'synced', 'a-regeln.docx' => 'synced', 'kaputt.pdf' => 'error', 'neu.pdf' => 'pending'];
        foreach ($files as $filename => $state) {
            $DB->insert_record('fredkicourseimport_map', ['cmid' => $cm->id, 'activityid' => $record->id,
                'pathnamehash' => sha1($filename), 'filename' => $filename, 'contenthash' => sha1($filename),
                'status' => $state, 'timecreated' => time(), 'timemodified' => time()]);
        }
        $status = $tools['course_data_status']->run(['courseid' => $course->id])['result'];
        $this->assertSame(['a-regeln.docx', 'b-handbuch.pdf'], $status['course_data_activities'][0]['transferred_documents']);
        $tools['course_data_sync']->run($tools['course_data_sync']->clean_args(['courseid' => $course->id]));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks('\\local_fredkicommander\\task\\sync_course_data'));

        // Without a knowledge base the trainer gets a clear message.
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($teacher->id, $other->id, 'editingteacher');
        $tool = registry::get(\context_course::instance($other->id), 'course_data_sync');
        $this->expectException(\moodle_exception::class);
        $tool->run($tool->clean_args(['courseid' => $other->id]));
    }

    /**
     * Another FredKI® address in the course data activity is refused.
     */
    public function test_other_server(): void {
        $this->setAdminUser();
        set_config('baseurl', 'https://other.test', 'mod_fredkicourseimport');
        $course = $this->getDataGenerator()->create_course();
        $tool = registry::get(\context_system::instance(), 'fredki_course_data', 'fredki');
        $this->expectException(\moodle_exception::class);
        $tool->run($tool->clean_args(['courseid' => $course->id, 'knowledgeid' => 'k2']));
    }
}
