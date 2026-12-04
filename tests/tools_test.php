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
 * Integration tests: every tool runs in a real Moodle and can be undone.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\plan
 * @covers     \local_fredkicommander\logger
 */
final class tools_test extends \advanced_testcase {
    /**
     * Runs a plan and checks that every step worked.
     *
     * @param \context $chat
     * @param array $plan
     * @return array results
     */
    protected function run_plan(\context $chat, array $plan): array {
        $results = plan::execute($chat, $plan);
        foreach ($results as $result) {
            $this->assertTrue($result['ok'], 'Step ' . $result['index'] . ' ' . $result['tool'] . ': ' . $result['error']);
        }
        $this->assertCount(count($plan), $results);
        return $results;
    }

    /**
     * Undoes all steps in reverse order.
     *
     * @param array $results
     */
    protected function undo_all(array $results): void {
        foreach (array_reverse($results) as $result) {
            if ($result['revertible']) {
                logger::revert($result['logid']);
            }
        }
    }

    /**
     * Settings and plugins.
     */
    public function test_settings_and_plugins(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sys = \context_system::instance();
        set_config('forcelogin', 0);
        $results = $this->run_plan($sys, [
            ['tool' => 'set_setting', 'args' => ['name' => 'forcelogin', 'value' => '1']],
            ['tool' => 'toggle_plugin', 'args' => ['component' => 'mod_workshop', 'enabled' => false]],
        ]);
        $this->assertEquals(1, get_config('core', 'forcelogin'));
        $this->assertFalse(in_array('workshop', \core_plugin_manager::instance()->get_enabled_plugins('mod') ?? []));
        $this->undo_all($results);
        $this->assertEquals(0, get_config('core', 'forcelogin'));
        $this->assertTrue(in_array('workshop', \core_plugin_manager::instance()->get_enabled_plugins('mod') ?? []));
    }

    /**
     * Categories, courses, sections, content, blocks and visibility.
     */
    public function test_course_building(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $sys = \context_system::instance();
        $results = $this->run_plan($sys, [
            ['tool' => 'create_category', 'args' => ['name' => 'Weiterbildung 2027']],
            ['tool' => 'create_course', 'args' => ['fullname' => 'Onboarding', 'shortname' => 'onb27',
                'categoryid' => '$1.id', 'numsections' => 3]],
            ['tool' => 'add_section', 'args' => ['courseid' => '$2.id', 'name' => 'Extra']],
            ['tool' => 'add_activity', 'args' => ['courseid' => '$2.id', 'section' => 1, 'type' => 'page',
                'name' => 'Kursregeln', 'content' => '<p>Seid nett.</p>']],
            ['tool' => 'add_activity', 'args' => ['courseid' => '$2.id', 'section' => 1, 'type' => 'forum',
                'name' => 'Allgemeiner Austausch', 'content' => 'Hier ist Platz für Fragen.']],
            ['tool' => 'add_activity', 'args' => ['courseid' => '$2.id', 'section' => 2, 'type' => 'assign',
                'name' => 'Erste Aufgabe', 'content' => 'Beschreibe dich kurz.', 'duedate' => '2030-01-31']],
            ['tool' => 'add_activity', 'args' => ['courseid' => '$2.id', 'section' => 0, 'type' => 'url',
                'name' => 'FredKI', 'url' => 'https://fredki.com']],
            ['tool' => 'set_activity_visibility', 'args' => ['cmid' => '$5.cmid', 'visible' => false]],
            ['tool' => 'add_block', 'args' => ['courseid' => '$2.id', 'block' => 'calendar_upcoming']],
            ['tool' => 'update_section', 'args' => ['courseid' => '$2.id', 'section' => 1, 'name' => 'Start']],
            ['tool' => 'update_course', 'args' => ['courseid' => '$2.id', 'fullname' => 'Onboarding 2027']],
        ]);
        $course = $DB->get_record('course', ['shortname' => 'onb27'], '*', MUST_EXIST);
        $this->assertEquals('Onboarding 2027', $course->fullname);
        $this->assertTrue($DB->record_exists('forum', ['course' => $course->id, 'name' => 'Allgemeiner Austausch']));
        $this->assertTrue($DB->record_exists('assign', ['course' => $course->id, 'name' => 'Erste Aufgabe']));
        $forum = $DB->get_record('forum', ['course' => $course->id, 'name' => 'Allgemeiner Austausch']);
        $forumcm = get_coursemodule_from_instance('forum', $forum->id, $course->id);
        $this->assertEquals(0, $forumcm->visible);
        $this->undo_all($results);
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'onb27']));
        $this->assertFalse($DB->record_exists('course_categories', ['name' => 'Weiterbildung 2027']));
    }

    /**
     * Every further activity type can be created with Moodle defaults, renamed and removed again.
     */
    public function test_all_activity_types(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $chat = \context_course::instance($course->id);
        $types = tool\add_activity::generic_types();
        $this->assertContains('glossary', $types);
        $this->assertContains('quiz', $types);
        $failed = [];
        foreach ($types as $type) {
            $results = plan::execute($chat, [['tool' => 'add_activity', 'args' => ['courseid' => $course->id,
                'section' => 1, 'type' => $type, 'name' => 'Test ' . $type]]]);
            if (!$results[0]['ok']) {
                $failed[] = $type . ': ' . $results[0]['error'];
                continue;
            }
            $this->assertTrue($DB->record_exists($type, ['course' => $course->id, 'name' => 'Test ' . $type]), $type);
            $this->undo_all($results);
            $this->assertFalse($DB->record_exists($type, ['course' => $course->id, 'name' => 'Test ' . $type]), $type);
        }
        $this->assertSame([], $failed, implode("\n", $failed));

        // Rename.
        $glossary = $this->getDataGenerator()->create_module('glossary', ['course' => $course->id, 'name' => 'Alt']);
        $results = $this->run_plan($chat, [['tool' => 'rename_activity', 'args' => ['cmid' => $glossary->cmid,
            'name' => 'Neu']]]);
        $this->assertEquals('Neu', $DB->get_field('glossary', 'name', ['id' => $glossary->id]));
        $this->undo_all($results);
        $this->assertEquals('Alt', $DB->get_field('glossary', 'name', ['id' => $glossary->id]));

        // Read and change activity settings.
        $read = registry::get($chat, 'get_activity_settings')->run(['cmid' => $glossary->cmid]);
        $fields = array_column($read['result']['settings'], 'field');
        $this->assertContains('allowcomments', $fields);
        $this->assertContains('groupmode', $fields);
        $this->assertNotContains('course', $fields);
        $DB->set_field('glossary', 'allowcomments', 0, ['id' => $glossary->id]);
        $results = $this->run_plan($chat, [
            ['tool' => 'update_activity_setting', 'args' => ['cmid' => $glossary->cmid, 'field' => 'allowcomments',
                'value' => 'yes']],
            ['tool' => 'update_activity_setting', 'args' => ['cmid' => $glossary->cmid, 'field' => 'entbypage',
                'value' => '25']],
            ['tool' => 'update_activity_setting', 'args' => ['cmid' => $glossary->cmid, 'field' => 'groupmode',
                'value' => '1']],
        ]);
        $this->assertEquals(1, $DB->get_field('glossary', 'allowcomments', ['id' => $glossary->id]));
        $this->assertEquals(25, $DB->get_field('glossary', 'entbypage', ['id' => $glossary->id]));
        $this->assertEquals(1, $DB->get_field('course_modules', 'groupmode', ['id' => $glossary->cmid]));
        $this->undo_all($results);
        $this->assertEquals(0, $DB->get_field('glossary', 'allowcomments', ['id' => $glossary->id]));
        $this->assertEquals(0, $DB->get_field('course_modules', 'groupmode', ['id' => $glossary->cmid]));

        // Protected or unknown fields are refused.
        $tool = registry::get($chat, 'update_activity_setting');
        foreach (['course', 'nosuchfield'] as $field) {
            try {
                $tool->preview(['cmid' => $glossary->cmid, 'field' => $field, 'value' => '1']);
                $this->fail('Field ' . $field . ' must be refused');
            } catch (\moodle_exception $e) {
                $this->assertEquals('unknownactivitysetting', $e->errorcode);
            }
        }

        // Choices: the display format can be given by value or by label.
        $read = registry::get($chat, 'get_activity_settings')->run(['cmid' => $glossary->cmid]);
        $display = array_values(array_filter($read['result']['settings'], fn($s) => $s['field'] === 'displayformat'))[0];
        $this->assertArrayHasKey('fullwithauthor', $display['choices']);
        $label = get_string('displayformatfullwithauthor', 'mod_glossary');
        $this->run_plan($chat, [['tool' => 'update_activity_setting', 'args' => ['cmid' => $glossary->cmid,
            'field' => 'displayformat', 'value' => $label]]]);
        $this->assertEquals('fullwithauthor', $DB->get_field('glossary', 'displayformat', ['id' => $glossary->id]));
        try {
            $tool->preview(['cmid' => $glossary->cmid, 'field' => 'displayformat', 'value' => 'nonsense']);
            $this->fail('Unknown display format must be refused');
        } catch (\moodle_exception $e) {
            $this->assertEquals('invalidchoice', $e->errorcode);
        }

        // Due dates of an assignment.
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $this->run_plan($chat, [['tool' => 'update_activity_setting', 'args' => ['cmid' => $assign->cmid,
            'field' => 'duedate', 'value' => '2030-05-01']]]);
        $this->assertEquals(make_timestamp(2030, 5, 1), $DB->get_field('assign', 'duedate', ['id' => $assign->id]));
    }

    /**
     * Calendar events for the site and for a course.
     */
    public function test_events(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $results = $this->run_plan(\context_system::instance(), [
            ['tool' => 'create_event', 'args' => ['name' => 'Sommerfest', 'start' => '2030-06-20 17:00']],
            ['tool' => 'create_event', 'args' => ['courseid' => $course->id, 'name' => 'Webinar',
                'start' => '2030-07-01 10:00', 'duration' => 90]],
        ]);
        $byname = function (string $name): array {
            global $DB;
            return $DB->get_records_select(
                'event',
                $DB->sql_compare_text('name') . ' = ' . $DB->sql_compare_text(':name'),
                ['name' => $name]
            );
        };
        $site = $byname('Sommerfest');
        $this->assertCount(1, $site);
        $this->assertEquals('site', reset($site)->eventtype);
        $webinar = $byname('Webinar');
        $this->assertEquals(5400, reset($webinar)->timeduration);
        $this->assertEquals($course->id, reset($webinar)->courseid);
        $this->undo_all($results);
        $this->assertCount(0, $byname('Sommerfest'));
        $this->assertCount(0, $byname('Webinar'));
    }

    /**
     * Categories can be renamed, moved and hidden.
     */
    public function test_update_category(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $parent = $this->getDataGenerator()->create_category(['name' => 'Parent']);
        $category = $this->getDataGenerator()->create_category(['name' => 'Child']);
        $results = $this->run_plan(\context_system::instance(), [
            ['tool' => 'update_category', 'args' => ['categoryid' => $category->id, 'name' => 'Renamed',
                'parentid' => $parent->id, 'visible' => false]],
        ]);
        $updated = \core_course_category::get($category->id, MUST_EXIST, true);
        $this->assertEquals('Renamed', $updated->name);
        $this->assertEquals($parent->id, $updated->parent);
        $this->assertEquals(0, $updated->visible);
        $this->undo_all($results);
        $restored = $DB->get_record('course_categories', ['id' => $category->id], '*', MUST_EXIST);
        $this->assertEquals('Child', $restored->name);
        $this->assertEquals(0, $restored->parent);
        $this->assertEquals(1, $restored->visible);
    }

    /**
     * Users, roles, cohorts, enrolments and groups.
     */
    public function test_people(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEmails();
        $sys = \context_system::instance();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $anna = $this->getDataGenerator()->create_user(['firstname' => 'Anna', 'city' => 'Bonn']);

        $results = $this->run_plan($sys, [
            ['tool' => 'create_user', 'args' => ['firstname' => 'Berta', 'lastname' => 'Beispiel',
                'email' => 'berta@example.com']],
            ['tool' => 'update_user', 'args' => ['userid' => $anna->id, 'city' => 'Köln', 'suspended' => true]],
            ['tool' => 'role_assignment', 'args' => ['userid' => $anna->id, 'role' => 'manager']],
            ['tool' => 'create_cohort', 'args' => ['name' => 'Team']],
            ['tool' => 'cohort_member', 'args' => ['cohortid' => '$4.id', 'userid' => '$1.id']],
            ['tool' => 'enrol_cohort', 'args' => ['courseid' => $course->id, 'cohortid' => '$4.id']],
            ['tool' => 'enrol_user', 'args' => ['courseid' => $course->id, 'userid' => $anna->id, 'role' => 'editingteacher']],
            ['tool' => 'set_enrol_method', 'args' => ['courseid' => $course->id, 'method' => 'self', 'enabled' => true,
                'key' => 'geheim']],
            ['tool' => 'create_group', 'args' => ['courseid' => $course->id, 'name' => 'Gruppe A']],
            ['tool' => 'group_member', 'args' => ['courseid' => $course->id, 'groupid' => '$9.id', 'userid' => $anna->id]],
        ]);
        $sink->close();

        $berta = $DB->get_record('user', ['email' => 'berta@example.com', 'deleted' => 0], '*', MUST_EXIST);
        $annanow = $DB->get_record('user', ['id' => $anna->id]);
        $this->assertEquals('Köln', $annanow->city);
        $this->assertEquals(1, $annanow->suspended);
        $this->assertTrue(user_has_role_assignment(
            $anna->id,
            $DB->get_field('role', 'id', ['shortname' => 'manager']),
            $sys->id
        ));
        $this->assertTrue(is_enrolled($coursecontext, $berta));
        $self = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $self->status);
        $this->assertEquals('geheim', $self->password);
        $this->assertTrue($DB->record_exists('groups_members', ['userid' => $anna->id]));

        $overview = plan::execute($sys, [['tool' => 'enrol_user', 'args' => ['courseid' => $course->id,
            'userid' => $anna->id, 'role' => 'nosuchrole']]]);
        $this->assertFalse($overview[0]['ok']);

        $this->undo_all($results);
        $annanow = $DB->get_record('user', ['id' => $anna->id]);
        $this->assertEquals('Bonn', $annanow->city);
        $this->assertEquals(0, $annanow->suspended);
        $this->assertFalse($DB->record_exists('cohort', ['name' => 'Team']));
        $this->assertFalse(is_enrolled($coursecontext, $anna));
        $this->assertTrue($DB->record_exists('user', ['id' => $berta->id, 'deleted' => 1]));
        $self = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $self->status);
    }

    /**
     * A teacher in a course chat cannot change site settings or other courses.
     */
    public function test_course_chat_limits(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $chat = \context_course::instance($course->id);
        $tools = registry::available($chat);
        $this->assertArrayNotHasKey('set_setting', $tools);
        $this->assertArrayNotHasKey('toggle_plugin', $tools);
        $this->assertArrayHasKey('add_section', $tools);
        // The course id is always the current course, whatever FredKI® says.
        $results = plan::execute($chat, [['tool' => 'add_section', 'args' => ['courseid' => $other->id, 'name' => 'X']]]);
        $this->assertTrue($results[0]['ok'], $results[0]['error']);
        $this->assertTrue($DB->record_exists('course_sections', ['course' => $course->id, 'name' => 'X']));
        $this->assertFalse($DB->record_exists('course_sections', ['course' => $other->id, 'name' => 'X']));
        $results = plan::execute($chat, [['tool' => 'set_setting', 'args' => ['name' => 'forcelogin', 'value' => '1']]]);
        $this->assertFalse($results[0]['ok']);
    }

    /**
     * A manager who may see the change log cannot undo a change of a site setting: only site administrators can.
     */
    public function test_revert_site_setting_needs_admin(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('forcelogin', 0);
        $chat = \context_system::instance();
        $results = plan::execute($chat, [['tool' => 'set_setting', 'args' => ['name' => 'forcelogin', 'value' => '1']]]);
        $this->assertTrue($results[0]['ok'], $results[0]['error']);

        $manager = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role(['archetype' => 'manager']);
        assign_capability('local/fredkicommander:viewlog', CAP_ALLOW, $roleid, $chat->id, true);
        role_assign($roleid, $manager->id, $chat->id);
        $this->setUser($manager);
        try {
            logger::revert($results[0]['logid']);
            $this->fail('A manager must not undo a change of a site setting.');
        } catch (\required_capability_exception $e) {
            $this->assertEquals('1', get_config('core', 'forcelogin'));
        }

        // The site administrator can.
        $this->setAdminUser();
        logger::revert($results[0]['logid']);
        $this->assertEquals('0', get_config('core', 'forcelogin'));
    }
}
