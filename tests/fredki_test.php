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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_fredki.php');

/**
 * Tests of the FredKI® chat (knowledge bases and agents in FredKI®).
 *
 * @package    local_fredkicommander
 * @category   test
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkicommander\fredki\api
 * @covers     \local_fredkicommander\tool\fredki_overview
 * @covers     \local_fredkicommander\tool\fredki_agent_settings
 * @covers     \local_fredkicommander\tool\fredki_create_knowledge
 * @covers     \local_fredkicommander\tool\fredki_create_agent
 * @covers     \local_fredkicommander\tool\fredki_link_knowledge
 * @covers     \local_fredkicommander\tool\fredki_unlink_knowledge
 * @covers     \local_fredkicommander\tool\fredki_update_agent
 * @covers     \local_fredkicommander\tool\fredki_create_api_key
 * @covers     \local_fredkicommander\external\fredki_check
 * @covers     \local_fredkicommander\tool\fredki_api_access
 */
final class fredki_test extends \advanced_testcase {
    /** @var fake_fredki */
    protected $fake;

    /**
     * Service account for the area "Kunde A" and the fake FredKI®.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('fredkiurl', 'https://fredki.test/admin/', 'local_fredkicommander');
        set_config('fredkiuser', 'svc', 'local_fredkicommander');
        set_config('fredkipassword', 'pw', 'local_fredkicommander');
        set_config('fredkifolder', 'Kunde A', 'local_fredkicommander');
        set_config('fredkipublish', 1, 'local_fredkicommander');
        $this->fake = new fake_fredki();
        api::$transport = $this->fake;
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
     * A FredKI® tool.
     *
     * @param string $name
     * @return tool\base
     */
    protected function tool(string $name): tool\base {
        return registry::get(\context_system::instance(), $name, 'fredki');
    }

    /**
     * The FredKI® tools are only offered in the FredKI® chat and only with the capability.
     */
    public function test_tools_offered(): void {
        $system = \context_system::instance();
        $fredki = array_keys(registry::available($system, 'fredki'));
        $this->assertContains('fredki_link_knowledge', $fredki);
        $this->assertNotContains('set_setting', $fredki);
        $site = array_keys(registry::available($system));
        $this->assertEmpty(array_filter($site, fn($name) => strpos($name, 'fredki_') === 0));

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertSame(['list_courses'], array_keys(registry::available($system, 'fredki')));
        $this->assertFalse(chat_context::fredki_available());
    }

    /**
     * The overview only shows the area of the site, with the links between agents and knowledge bases.
     */
    public function test_overview_area(): void {
        $result = $this->tool('fredki_overview')->run([])['result'];
        $this->assertSame(['Lernbegleiter', 'Workflow-Bot'], array_column($result['agents'], 'name'));
        $this->assertSame(['Handbuch', 'Kurs Onboarding'], array_column($result['knowledge_bases'], 'name'));
        $this->assertSame(['Lernbegleiter', 'Workflow-Bot'], $result['knowledge_bases'][0]['used_by_agents']);

        $this->expectException(\moodle_exception::class);
        $this->tool('fredki_agent_settings')->run(['agentid' => 'ab']);
    }

    /**
     * New knowledge base, connected with an agent in one plan; undo.
     */
    public function test_create_and_link(): void {
        $plan = [
            ['tool' => 'fredki_create_knowledge', 'args' => ['name' => 'Onboarding 2027']],
            ['tool' => 'fredki_link_knowledge', 'args' => ['agentid' => 'a1', 'knowledgeid' => '$1.id']],
        ];
        $results = plan::execute(\context_system::instance(), $plan, 'fredki');
        $this->assertTrue($results[0]['ok'] && $results[1]['ok']);
        $new = array_key_last($this->fake->knowledge);
        $this->assertSame('kf-a', $this->fake->knowledge[$new]['folder_id']);
        $this->assertSame(['k1', $new], $this->fake->apps['a1']['knowledge']);
        $this->assertSame('a1', end($this->fake->published));

        api::reset();
        logger::revert($results[1]['logid']);
        $this->assertSame(['k1'], $this->fake->apps['a1']['knowledge']);
        api::reset();
        logger::revert($results[0]['logid']);
        $this->assertArrayNotHasKey($new, $this->fake->knowledge);

        // The same plan is not possible in the Moodle site chat.
        $results = plan::execute(\context_system::instance(), [$plan[0]]);
        $this->assertFalse($results[0]['ok']);
    }

    /**
     * Changing a prompt keeps the knowledge bases of a simple agent; undo sets the old prompt.
     */
    public function test_update_keeps_knowledge(): void {
        $tool = $this->tool('fredki_update_agent');
        $out = $tool->run($tool->clean_args(['agentid' => 'a1', 'field' => 'systemprompt', 'value' => 'Antworte kurz.']));
        $this->assertSame('Antworte kurz.', $this->fake->apps['a1']['model_setting']['system']);
        $this->assertSame(['k1'], $this->fake->apps['a1']['knowledge']);
        api::reset();
        $tool->revert($out['undo']);
        $this->assertSame('Du bist nett.', $this->fake->apps['a1']['model_setting']['system']);
        $this->assertSame(['k1'], $this->fake->apps['a1']['knowledge']);

        $this->expectException(\moodle_exception::class);
        $tool->run($tool->clean_args(['agentid' => 'w1', 'field' => 'systemprompt', 'value' => 'x']));
    }

    /**
     * Knowledge bases of a workflow agent are set in its knowledge search node.
     */
    public function test_workflow_link(): void {
        $tool = $this->tool('fredki_link_knowledge');
        $tool->run($tool->clean_args(['agentid' => 'w1', 'knowledgeid' => 'k2']));
        $node = $this->fake->apps['w1']['work_flow']['nodes'][1]['properties']['node_data'];
        $this->assertSame(['k1', 'k2'], $node['knowledge_id_list']);
    }

    /**
     * A filled knowledge base is not deleted when creating it is undone.
     */
    public function test_undo_filled_knowledge(): void {
        $tool = $this->tool('fredki_create_knowledge');
        $out = $tool->run($tool->clean_args(['name' => 'Neu']));
        $this->fake->knowledge[$out['result']['id']]['document_count'] = 3;
        api::reset();
        $this->expectException(\moodle_exception::class);
        $tool->revert($out['undo']);
    }

    /**
     * New agent with knowledge bases and an API key; the key is not kept in the change log.
     */
    public function test_agent_and_key(): void {
        $plan = [
            ['tool' => 'fredki_create_agent', 'args' => ['name' => 'Kursassistent', 'knowledgeids' => 'k2,k1']],
            ['tool' => 'fredki_create_api_key', 'args' => ['agentid' => '$1.id']],
        ];
        $results = plan::execute(\context_system::instance(), $plan, 'fredki');
        $this->assertTrue($results[0]['ok'], $results[0]['error']);
        $this->assertTrue($results[1]['ok'], $results[1]['error']);
        $id = array_key_last($this->fake->apps);
        $this->assertSame(['k2', 'k1'], $this->fake->apps[$id]['knowledge']);
        $this->assertTrue($this->fake->apps[$id]['enable_api_key']);
        $this->assertSame('af-a', $this->fake->apps[$id]['folder_id']);
        $secret = 'agent-' . md5((string)array_key_first($this->fake->keys));
        $this->assertStringContainsString($secret, $results[1]['summary']);
        $this->assertStringContainsString('https://fredki.test/chat/api/' . $id . '/chat/completions', $results[1]['summary']);
        global $DB;
        $this->assertStringNotContainsString($secret, $DB->get_field(logger::TABLE, 'summary', ['id' => $results[1]['logid']]));
    }

    /**
     * The check in the settings uses the values of the form and lists folders and models.
     */
    public function test_check_connection(): void {
        set_config('fredkiurl', '', 'local_fredkicommander');
        $result = external\fredki_check::execute('https://fredki.test', 'svc', '', 'default', '/admin');
        $this->assertTrue($result['ok'], $result['message']);
        $folders = array_column($result['folders'], null, 'name');
        $this->assertTrue($folders['Kunde A']['knowledge'] && $folders['Kunde A']['agents']);
        $this->assertFalse($folders['Kurse']['agents']);
        $this->assertSame(['Qwen', 'Mistral'], $result['llm']);
        $this->assertSame(['bge-m3'], $result['embedding']);
        // The saved settings are used again afterwards.
        $this->assertSame('', api::baseurl());

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        external\fredki_check::execute('https://fredki.test', 'svc', 'pw');
    }

    /**
     * API key access can be switched on for all agents of the area at once, and back.
     */
    public function test_api_access(): void {
        $tool = $this->tool('fredki_api_access');
        $out = $tool->run($tool->clean_args(['all' => 1]));
        $this->assertEqualsCanonicalizing(['a1', 'w1'], $out['result']['agents']);
        $this->assertTrue($this->fake->apps['a1']['enable_api_key']);
        $this->assertArrayNotHasKey('enable_api_key', $this->fake->apps['ab']);
        api::reset();
        $tool->revert($out['undo']);
        $this->assertFalse($this->fake->apps['a1']['enable_api_key']);
    }

    /**
     * A missing folder gives a clear message.
     */
    public function test_missing_folder(): void {
        set_config('fredkifolder', 'Kunde X', 'local_fredkicommander');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Kunde X');
        $this->tool('fredki_overview')->run([]);
    }

    /**
     * Values of AI chat nodes are found and changed, also inside loops; an empty model setting is sent as an object.
     */
    public function test_workflow_nodes(): void {
        $inner = ['id' => 'c2', 'type' => api::CHATNODE, 'properties' => ['stepName' => 'Loop AI',
            'node_data' => ['system' => 'inner']]];
        $workflow = ['nodes' => [
            ['id' => 'b', 'type' => api::BASENODE, 'properties' => ['node_data' => ['prologue' => 'Hi']]],
            ['id' => 'c1', 'type' => api::CHATNODE, 'properties' => ['stepName' => 'AI Chat',
                'node_data' => ['system' => 'old', 'dialogue_number' => 1]]],
            ['id' => 'l', 'type' => 'loop-node', 'properties' => ['node_data' => ['loop_body' => ['nodes' => [$inner]]]]],
        ]];
        $nodes = api::nodes_of_type($workflow, api::CHATNODE);
        $this->assertSame(['AI Chat', 'Loop AI'], array_map([api::class, 'node_name'], $nodes));
        // A workflow broken by an earlier version (objects sent back as lists) is repaired; lists stay lists.
        $object = api::repair_workflow(json_decode('{"nodes":[{"id":"b","type":"base-node","properties":{"config":[],' .
            '"node_data":{"prologue":"Hi"}}},{"id":"s","type":"start-node","properties":{"config":{"chatFields":[]}}}],' .
            '"edges":[{"id":"e","properties":[]}]}'));
        $this->assertSame(
            '{"nodes":[{"id":"b","type":"base-node","properties":{"config":{},"node_data":{"prologue":"Hi"}}},' .
            '{"id":"s","type":"start-node","properties":{"config":{"chatFields":[]}}}],"edges":[{"id":"e","properties":{}}]}',
            json_encode($object)
        );
        api::node_data(api::object_nodes($object)[0])->prologue = 'Hello';
        $this->assertSame('Hello', $object->nodes[0]->properties->node_data->prologue);
        $this->assertSame('{}', json_encode(api::model_setting_object(['default_model_setting' => []])));
    }
}
