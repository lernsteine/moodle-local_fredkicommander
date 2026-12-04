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
 * Tests of the report tools.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\report_data
 * @covers     \local_fredkicommander\tool\course_report
 * @covers     \local_fredkicommander\tool\site_report
 * @covers     \local_fredkicommander\pseudonyms
 * @covers     \local_fredkicommander\tool\list_courses
 */
final class reports_test extends \advanced_testcase {
    /**
     * Writes one entry into the standard log.
     *
     * @param int $userid
     * @param \stdClass $course
     * @param \context $context
     * @param int $time
     */
    protected function log(int $userid, \stdClass $course, \context $context, int $time): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', (object)[
            'eventname' => '\\core\\event\\course_viewed',
            'component' => 'core',
            'action' => 'viewed',
            'target' => 'course',
            'crud' => 'r',
            'edulevel' => 2,
            'contextid' => $context->id,
            'contextlevel' => $context->contextlevel,
            'contextinstanceid' => $context->instanceid,
            'userid' => $userid,
            'courseid' => $course->id,
            'anonymous' => 0,
            'timecreated' => $time,
            'origin' => 'web',
        ]);
    }

    /**
     * Time spent, sessions, activities, completion and grades of a course; statistics of the site.
     */
    public function test_reports(): void {
        global $DB;
        $this->resetAfterTest();
        pseudonyms::reset();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $page = $gen->create_module('page', ['course' => $course->id, 'name' => 'Einführung', 'completion' => 1]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $anna = $gen->create_and_enrol($course, 'student', ['firstname' => 'Anna', 'lastname' => 'A']);
        $ben = $gen->create_and_enrol($course, 'student', ['firstname' => 'Ben', 'lastname' => 'B']);
        $coursecontext = \context_course::instance($course->id);
        $pagecontext = \context_module::instance($page->cmid);

        // Anna: 20 minutes, a long pause, then 5 minutes: 25 minutes in 2 sessions.
        $start = time() - 3 * DAYSECS;
        foreach ([0, 600, 1200, 7200, 7500] as $offset) {
            $this->log($anna->id, $course, $offset == 600 ? $pagecontext : $coursecontext, $start + $offset);
        }
        // Ben: one single click, so no time.
        $this->log($ben->id, $course, $coursecontext, $start + 100);
        $DB->insert_record('user_lastaccess', ['userid' => $anna->id, 'courseid' => $course->id, 'timeaccess' => $start + 7500]);
        $this->setAdminUser();
        $completion = new \completion_info($course);
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $completion->update_state($cm, COMPLETION_COMPLETE, $anna->id);

        $this->setUser($teacher);
        $chat = $coursecontext;
        $this->assertArrayHasKey('course_report', registry::available($chat));
        $this->assertArrayNotHasKey('site_report', registry::available($chat));
        $tool = registry::get($chat, 'course_report');

        $users = $tool->run(['courseid' => $course->id, 'report' => 'users'])['result'];
        $this->assertEquals(3, $users['participants']);
        $first = $users['users'][0];
        // FredKI® only sees a pseudonym; the real name goes to the browser.
        $this->assertEquals('[[user:' . $anna->id . ']]', $first['name']);
        $this->assertContains(['id' => (int)$anna->id, 'name' => 'Anna A'], pseudonyms::names());
        $this->assertEquals(25, $first['minutes']);
        $this->assertEquals('25 min', $first['timespent']);
        $this->assertEquals(2, $first['sessions']);
        $this->assertEquals(5, $first['actions']);
        $this->assertEquals(1, $first['completedactivities']);

        $one = $tool->run(['courseid' => $course->id, 'report' => 'users', 'userid' => $ben->id])['result'];
        $this->assertCount(1, $one['users']);
        $this->assertEquals(0, $one['users'][0]['minutes']);

        $overview = $tool->run(['courseid' => $course->id])['result'];
        $this->assertEquals('25 min', $overview['totaltime']);
        $this->assertEquals(2, $overview['activeinperiod']);
        $this->assertEquals(6, $overview['actionsinperiod']);
        $this->assertEquals(1, $overview['activelast7days']);
        $this->assertEquals(2, $overview['neveraccessed']);

        $activities = $tool->run(['courseid' => $course->id, 'report' => 'activities'])['result'];
        $this->assertEquals('Einführung', $activities['activities'][0]['name']);
        $this->assertEquals(1, $activities['activities'][0]['views']);
        $this->assertEquals(1, $activities['activities'][0]['completed']);

        $done = $tool->run(['courseid' => $course->id, 'report' => 'completion'])['result'];
        $this->assertEquals(1, $done['activities'][0]['completed']);
        $this->assertEquals(33, $done['activities'][0]['percent']);

        $grades = $tool->run(['courseid' => $course->id, 'report' => 'grades'])['result'];
        $this->assertEquals(3, $grades['participants']);
        $this->assertArrayHasKey('gradeitems', $grades);

        // Without pseudonyms FredKI® sees the names.
        set_config('pseudonymise', 0, 'local_fredkicommander');
        $plain = $tool->run(['courseid' => $course->id, 'report' => 'users', 'userid' => $anna->id])['result'];
        $this->assertEquals('Anna A', $plain['users'][0]['name']);
        set_config('pseudonymise', 1, 'local_fredkicommander');

        // A period that ends before the log entries: no time.
        $old = $tool->run(['courseid' => $course->id, 'report' => 'overview', 'days' => 1])['result'];
        $this->assertEquals('0 min', $old['totaltime']);

        // Students cannot read reports.
        $this->setUser($anna);
        $this->assertArrayNotHasKey('course_report', registry::available($chat));

        // Statistics of the whole site.
        $this->setAdminUser();
        $site = registry::get(\context_system::instance(), 'site_report')->run([])['result'];
        $this->assertGreaterThanOrEqual(4, $site['users']);
        $this->assertEquals($course->id, $site['mostactivecourses'][0]['courseid']);
        $this->assertEquals(2, $site['mostactivecourses'][0]['activeusers']);
    }

    /**
     * The course list gives the number of participants and sorts by it.
     */
    public function test_list_courses_by_participants(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $small = $gen->create_course(['fullname' => 'Klein']);
        $big = $gen->create_course(['fullname' => 'Groß']);
        $gen->create_course(['fullname' => 'Leer']);
        $gen->create_and_enrol($small, 'student');
        for ($i = 0; $i < 3; $i++) {
            $gen->create_and_enrol($big, 'student');
        }
        $this->setAdminUser();
        $tool = registry::get(\context_system::instance(), 'list_courses');
        $courses = $tool->run(['sort' => 'participants'])['result']['courses'];
        $this->assertEquals($big->id, $courses[0]['id']);
        $this->assertEquals(3, $courses[0]['participants']);
        $this->assertEquals(1, $courses[1]['participants']);
        $this->assertEquals(0, $courses[2]['participants']);
    }
}
