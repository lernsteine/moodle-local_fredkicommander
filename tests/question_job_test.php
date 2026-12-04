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
 * Tests of quiz questions written in the background.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\question_job
 * @covers     \local_fredkicommander\external\questions
 * @covers     \local_fredkicommander\task\write_questions
 */
final class question_job_test extends \advanced_testcase {
    /**
     * Start, background task, failure without a configured AI server, stop and access of other users.
     */
    public function test_job(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('endpoint', '', 'local_fredkicommander');
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $chat = \context_course::instance($course->id);

        $status = external\questions::execute('start', $chat->id, 0, $quiz->cmid, 7, 'Methodik', 'Ein Text über Methodik.');
        $this->assertEquals('queued', $status['status']);
        $this->assertEquals(7, $status['total']);
        $tasks = \core\task\manager::get_adhoc_tasks(task\write_questions::class);
        $this->assertCount(1, $tasks);

        // Without an AI server every batch fails: the job stops after a few tries with an error.
        question_job::run($status['jobid']);
        $status = external\questions::execute('status', $chat->id, $status['jobid']);
        $this->assertEquals('failed', $status['status']);
        $this->assertEquals(0, $status['done']);
        $this->assertNotEmpty($status['error']);

        // A queued job can be stopped before it runs.
        $second = external\questions::execute('start', $chat->id, 0, $quiz->cmid, 3);
        $stopped = external\questions::execute('stop', $chat->id, $second['jobid']);
        $this->assertEquals('stopped', $stopped['status']);
        question_job::run($second['jobid']);
        $this->assertEquals('stopped', $DB->get_field('local_fredkicommander_job', 'status', ['id' => $second['jobid']]));

        // The open chat writes the batches itself, one per call, without the cron.
        $third = external\questions::execute('start', $chat->id, 0, $quiz->cmid, 3, '', 'Ein Text.');
        $step = external\questions::execute('step', $chat->id, $third['jobid']);
        $this->assertEquals('running', $step['status']);
        $this->assertNotEmpty($step['error']);
        $this->assertEquals(1, $DB->get_field('local_fredkicommander_job', 'failures', ['id' => $third['jobid']]));
        external\questions::execute('step', $chat->id, $third['jobid']);
        $step = external\questions::execute('step', $chat->id, $third['jobid']);
        $this->assertEquals('failed', $step['status']);

        // A running job stops at the next step.
        $fourth = external\questions::execute('start', $chat->id, 0, $quiz->cmid, 3, '', 'Ein Text.');
        external\questions::execute('step', $chat->id, $fourth['jobid']);
        $this->assertEquals('stopping', external\questions::execute('stop', $chat->id, $fourth['jobid'])['status']);
        $this->assertEquals('stopped', external\questions::execute('step', $chat->id, $fourth['jobid'])['status']);

        // Other users cannot see the job.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $this->expectException(\dml_missing_record_exception::class);
        external\questions::execute('status', $chat->id, $second['jobid']);
    }
}
