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
 * Tests for images, the order of activities and deleting, moving and duplicating them.
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\images
 * @covers     \local_fredkicommander\tool\manage_activity
 * @covers     \local_fredkicommander\tool\set_course_image
 * @covers     \local_fredkicommander\tool\add_image
 * @covers     \local_fredkicommander\tool\search_images
 * @covers     \local_fredkicommander\tool\set_image_size
 */
final class images_test extends \advanced_testcase {
    /**
     * Resets the test results of the image search.
     */
    protected function tearDown(): void {
        images::$testresults = null;
        images::reset_search();
        parent::tearDown();
    }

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
        return $results;
    }

    /**
     * Course module ids of a section in their order.
     *
     * @param int $courseid
     * @param int $section
     * @return int[]
     */
    protected function sequence(int $courseid, int $section): array {
        global $DB;
        $sequence = $DB->get_field('course_sections', 'sequence', ['course' => $courseid, 'section' => $section]);
        return array_map('intval', array_values(array_filter(explode(',', (string)$sequence))));
    }

    /**
     * Attaches a small image for the current user.
     */
    protected function attach_image(): void {
        $path = make_request_directory() . '/bild.png';
        file_put_contents($path, images::test_png());
        images::store_upload($path, 'bild.png');
    }

    /**
     * A new activity can be put at the top of its section.
     */
    public function test_add_activity_at_top(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $first = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 0]);
        $chat = \context_course::instance($course->id);
        $results = $this->run_plan($chat, [
            ['tool' => 'add_activity', 'args' => ['section' => 0, 'type' => 'label', 'name' => 'Willkommen',
                'content' => '<p>Willkommen</p>', 'position' => 'top']],
        ]);
        $sequence = $this->sequence($course->id, 0);
        $this->assertCount(2, $sequence);
        $this->assertEquals($first->cmid, $sequence[1]);
        $this->assertNotEquals($first->cmid, $sequence[0]);
        $this->assertTrue($results[0]['revertible']);
    }

    /**
     * Activities can be moved, duplicated and deleted, and every step can be undone.
     */
    public function test_manage_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 1, 'tool_recyclebin');
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $a = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'A']);
        $b = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'B']);
        $chat = \context_course::instance($course->id);

        // Move B to section 2, then undo.
        $move = $this->run_plan($chat, [
            ['tool' => 'manage_activity', 'args' => ['cmid' => $b->cmid, 'action' => 'move', 'section' => 2]],
        ]);
        $this->assertEquals([(int)$a->cmid], $this->sequence($course->id, 1));
        $this->assertEquals([(int)$b->cmid], $this->sequence($course->id, 2));
        logger::revert($move[0]['logid']);
        $this->assertEquals([(int)$a->cmid, (int)$b->cmid], $this->sequence($course->id, 1));

        // Move B before A in the same section.
        $this->run_plan($chat, [
            ['tool' => 'manage_activity', 'args' => ['cmid' => $b->cmid, 'action' => 'move', 'position' => 'top']],
        ]);
        $this->assertEquals([(int)$b->cmid, (int)$a->cmid], $this->sequence($course->id, 1));

        // Duplicate A, then undo.
        $dup = $this->run_plan($chat, [
            ['tool' => 'manage_activity', 'args' => ['cmid' => $a->cmid, 'action' => 'duplicate']],
        ]);
        $this->assertCount(3, $this->sequence($course->id, 1));
        logger::revert($dup[0]['logid']);
        $this->assertCount(2, $DB->get_records('page', ['course' => $course->id]));

        // Delete A: it goes into the recycle bin and comes back with undo.
        $delete = $this->run_plan($chat, [
            ['tool' => 'manage_activity', 'args' => ['cmid' => $a->cmid, 'action' => 'delete']],
        ]);
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $a->cmid]));
        $this->assertTrue($delete[0]['revertible']);
        logger::revert($delete[0]['logid']);
        $this->assertTrue($DB->record_exists('page', ['course' => $course->id, 'name' => 'A']));
    }

    /**
     * An attached image becomes the course image; undo brings back the state before.
     */
    public function test_set_course_image(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->attach_image();
        $results = $this->run_plan($context, [
            ['tool' => 'set_course_image', 'args' => ['image' => 'attached']],
        ]);
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false);
        $this->assertCount(1, $files);
        $this->assertEquals('bild.png', reset($files)->get_filename());
        logger::revert($results[0]['logid']);
        $this->assertEmpty($fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false));
    }

    /**
     * Images of the search: shown on the course page with a credit line; the course image needs a free image.
     */
    public function test_search_and_add_image(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback(); // A refused step rolls back its own transaction.
        $this->setAdminUser();
        set_config('imagesearch', 1, 'local_fredkicommander');
        images::$testresults = ['economics' => [
            ['id' => 'abc-1', 'url' => 'https://images.example.org/1.jpg', 'title' => 'Market', 'creator' => 'Ana',
                'license' => 'by', 'license_version' => '4.0', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
                'foreign_landing_url' => 'https://images.example.org/1'],
            ['id' => 'abc-2', 'url' => 'https://images.example.org/2.jpg', 'title' => 'Coins', 'creator' => 'Ben',
                'license' => 'cc0', 'license_version' => '1.0'],
        ]];
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 0]);
        $chat = \context_course::instance($course->id);

        $tools = registry::available($chat);
        $this->assertArrayHasKey('search_images', $tools);
        $found = $tools['search_images']->run(['query' => 'economics'])['result']['images'];
        $this->assertCount(2, $found);
        // Nothing for several words: the search tries again with fewer words.
        $fewer = $tools['search_images']->run(['query' => 'economics sheep meadow'])['result']['images'];
        $this->assertCount(2, $fewer);
        $this->assertTrue($found[0]['needs_credit']);
        $this->assertFalse($found[1]['needs_credit']);

        // A course image that needs credit is refused.
        $refused = plan::execute($chat, [['tool' => 'set_course_image', 'args' => ['image' => 'openverse:abc-1']]]);
        $this->assertFalse($refused[0]['ok']);

        $this->run_plan($chat, [
            ['tool' => 'set_course_image', 'args' => ['image' => 'openverse:abc-2']],
            ['tool' => 'add_image', 'args' => ['image' => 'openverse:abc-1', 'alt' => 'Marktplatz']],
        ]);
        $sequence = $this->sequence($course->id, 0);
        $label = get_coursemodule_from_id('label', $sequence[0], $course->id, false, MUST_EXIST);
        $intro = $DB->get_field('label', 'intro', ['id' => $label->instance]);
        $this->assertStringContainsString('@@PLUGINFILE@@/market.png', $intro);
        $this->assertStringContainsString('Ana', $intro);
        $labelcontext = \context_module::instance($label->id);
        $files = get_file_storage()->get_area_files($labelcontext->id, 'mod_label', 'intro', 0, 'id', false);
        $this->assertCount(1, $files);

        // Unknown references are not accepted.
        $unknown = plan::execute($chat, [['tool' => 'add_image', 'args' => ['image' => 'openverse:nothing']]]);
        $this->assertFalse($unknown[0]['ok']);
    }

    /**
     * Without the setting there is no image search.
     */
    public function test_search_off_by_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertArrayNotHasKey('search_images', registry::available(\context_system::instance()));
    }

    /**
     * Placeholders instead of real contents are found.
     */
    public function test_fake_content(): void {
        $this->assertTrue(agent::fake_content(['content' => '<img src="https://example.com/bild.jpg">']));
        $this->assertTrue(agent::fake_content(['content' => 'Bitte Bild-URL einfügen']));
        $this->assertTrue(agent::fake_content(['content' => '<img src="#" alt="">']));
        $this->assertFalse(agent::fake_content(['content' => '<p>Willkommen im Kurs Volkswirtschaft</p>']));
        $this->assertFalse(agent::fake_content(['name' => 'imageurl', 'value' => '1']));
        $this->assertTrue(agent::fake_plan([['tool' => 'add_activity', 'args' => ['content' => 'Platzhalter']]]));
    }

    /**
     * An image ref in HTML becomes an add_image step.
     */
    public function test_image_step(): void {
        $html = '<img src="openverse:39d8b392-29e2" alt="Schaf auf dem Weg">';
        [$tool, $args] = agent::image_step('update_activity_setting', ['cmid' => 221, 'field' => 'content', 'value' => $html]);
        $this->assertEquals('add_image', $tool);
        $this->assertEquals(['image' => 'openverse:39d8b392-29e2', 'alt' => 'Schaf auf dem Weg', 'cmid' => 221], $args);
        $label = ['type' => 'label', 'section' => 1, 'content' => '<img src="attached">'];
        [$tool, $args] = agent::image_step('add_activity', $label);
        $this->assertEquals('add_image', $tool);
        $this->assertEquals(['image' => 'attached', 'section' => 1], $args);
        [$tool] = agent::image_step('add_activity', ['type' => 'label', 'content' => '<p>Text</p>']);
        $this->assertEquals('add_activity', $tool);
    }

    /**
     * An image can be added to an existing text and media area, and undo restores it; "content" of a label is its text.
     */
    public function test_image_into_label(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id, 'intro' => '<p>Schaf</p>']);
        $chat = \context_course::instance($course->id);
        $this->attach_image();
        $results = $this->run_plan($chat, [
            ['tool' => 'update_activity_setting', 'args' => ['cmid' => $label->cmid, 'field' => 'content',
                'value' => '<p>Ein Schaf</p>']],
            ['tool' => 'add_image', 'args' => ['image' => 'attached', 'cmid' => $label->cmid, 'alt' => 'Schaf']],
        ]);
        $intro = $DB->get_field('label', 'intro', ['id' => $label->id]);
        $this->assertStringStartsWith('<p>Ein Schaf</p>', $intro);
        $this->assertStringContainsString('@@PLUGINFILE@@/bild.png', $intro);
        $context = \context_module::instance($label->cmid);
        $this->assertCount(1, get_file_storage()->get_area_files($context->id, 'mod_label', 'intro', 0, 'id', false));
        logger::revert($results[1]['logid']);
        $this->assertEquals('<p>Ein Schaf</p>', $DB->get_field('label', 'intro', ['id' => $label->id]));
        $this->assertEmpty(get_file_storage()->get_area_files($context->id, 'mod_label', 'intro', 0, 'id', false));
    }

    /**
     * The course image is only changed when the user asks for it.
     */
    public function test_course_image_guard(): void {
        $plan = [['tool' => 'set_course_image', 'args' => ['image' => 'openverse:abc']]];
        $moved = agent::course_image_guard($plan, 'bitte erstelle ein Bild von einem Schaf im Kurs');
        $this->assertEquals([['tool' => 'add_image', 'args' => ['image' => 'openverse:abc', 'section' => 0,
            'position' => 'top']]], $moved);
        $this->assertEquals($plan, agent::course_image_guard($plan, 'mach ein Schaf zum Kursbild'));
        $this->assertEquals($plan, agent::course_image_guard($plan, 'set a sheep as course image'));
    }

    /**
     * The displayed size of images can be changed and undone.
     */
    public function test_set_image_size(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback(); // The last step fails and rolls back its own transaction.
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $intro = '<p>Schaf</p><img src="@@PLUGINFILE@@/a.png" alt="A" style="width: 100%; height: auto;">' .
            '<img src="@@PLUGINFILE@@/b.png" alt="B" width="800" height="600">';
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id, 'intro' => $intro]);
        $chat = \context_course::instance($course->id);
        $results = $this->run_plan($chat, [
            ['tool' => 'set_image_size', 'args' => ['cmid' => $label->cmid, 'width' => '300', 'image' => 1,
                'align' => 'center']],
            ['tool' => 'set_image_size', 'args' => ['cmid' => $label->cmid, 'width' => '50 %', 'image' => 2]],
        ]);
        $new = $DB->get_field('label', 'intro', ['id' => $label->id]);
        $this->assertStringContainsString('width="300"', $new);
        $this->assertStringContainsString('width: 300px', $new);
        $this->assertStringContainsString('margin-left: auto', $new);
        $this->assertStringContainsString('width: 50%', $new);
        $this->assertStringNotContainsString('height="600"', $new);
        logger::revert($results[1]['logid']);
        logger::revert($results[0]['logid']);
        $this->assertEquals($intro, $DB->get_field('label', 'intro', ['id' => $label->id]));
        $empty = $this->getDataGenerator()->create_module('label', ['course' => $course->id, 'intro' => '<p>Text</p>']);
        $none = plan::execute($chat, [['tool' => 'set_image_size', 'args' => ['cmid' => $empty->cmid, 'width' => '200']]]);
        $this->assertFalse($none[0]['ok']);
    }

    /**
     * If Openverse refuses (e.g. HTTP 403 for a data centre), the search uses Wikimedia Commons.
     */
    public function test_wikimedia_fallback(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('imagesearch', 1, 'local_fredkicommander');
        images::reset_search();
        images::$testresults = [];
        images::$testopenversefail = 'HTTP 403';
        $info = function (string $license, string $short, string $mime = 'image/jpeg'): array {
            return [[
                'url' => 'https://upload.example.org/x.jpg', 'thumburl' => 'https://upload.example.org/x-1600.jpg',
                'descriptionurl' => 'https://commons.example.org/File:x.jpg', 'mime' => $mime,
                'width' => 2000, 'height' => 1500,
                'extmetadata' => [
                    'License' => ['value' => $license], 'LicenseShortName' => ['value' => $short],
                    'Artist' => ['value' => '<a href="https://example.org">Ana</a>'],
                    'ObjectName' => ['value' => 'Market place'],
                ],
            ]];
        };
        images::$testwikimedia = ['market' => ['query' => ['pages' => [
            ['pageid' => 12, 'index' => 2, 'title' => 'File:Coins.jpg', 'imageinfo' => $info('cc0', 'CC0')],
            ['pageid' => 11, 'index' => 1, 'title' => 'File:Market.jpg', 'imageinfo' => $info('cc-by-sa-4.0', 'CC BY-SA 4.0')],
            ['pageid' => 13, 'index' => 3, 'title' => 'File:Gfdl.jpg', 'imageinfo' => $info('gfdl', 'GFDL')],
            ['pageid' => 14, 'index' => 4, 'title' => 'File:Map.svg', 'imageinfo' => $info('cc0', 'CC0', 'image/svg+xml')],
        ]]]];
        $found = images::search('market', false, 5);
        $this->assertEquals(['wikimedia:11', 'wikimedia:12'], array_column($found, 'ref'));
        $this->assertTrue($found[0]['needs_credit']);
        $this->assertEquals('Ana', $found[0]['creator']);
        $this->assertEquals('CC BY-SA 4.0', $found[0]['license']);
        $this->assertFalse($found[1]['needs_credit']);
        $this->assertStringContainsString('Market place', images::describe('wikimedia:11')['credit']);
        // Only free images for the course image.
        $this->assertEquals(['wikimedia:12'], array_column(images::search('market', true, 5), 'ref'));
        // Nothing found on Wikimedia Commons either: an empty list, no error.
        $this->assertEquals([], images::search('nothing', false, 5));
    }
}
