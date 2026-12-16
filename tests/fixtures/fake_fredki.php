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
 * In-memory FredKI® admin API for the unit tests.
 *
 * It follows the behaviour of FredKI® (lernsteine/FredKI): folder trees, lists per folder, [record, id] when a
 * knowledge base is created, publishing, and simple agents that lose their knowledge bases when a change is sent
 * without the list.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_fredki {
    /** @var array knowledge bases by id */
    public $knowledge = [];
    /** @var array agents by id */
    public $apps = [];
    /** @var array API keys: key id => agent id */
    public $keys = [];
    /** @var array ids of published agents, in order */
    public $published = [];
    /** @var int counter for new ids */
    public $n = 0;
    /** @var array folder trees by source */
    protected $folders = [];

    /**
     * Two areas ("Kunde A" with a subfolder and "Kunde B"), knowledge bases and agents in both.
     */
    public function __construct() {
        $this->folders['KNOWLEDGE'] = ['id' => 'default', 'name' => 'root', 'children' => [
            ['id' => 'kf-a', 'name' => 'Kunde A', 'children' => [['id' => 'kf-a1', 'name' => 'Kurse', 'children' => []]]],
            ['id' => 'kf-b', 'name' => 'Kunde B', 'children' => []],
        ]];
        $this->folders['APPLICATION'] = ['id' => 'default', 'name' => 'root', 'children' => [
            ['id' => 'af-a', 'name' => 'Kunde A', 'children' => []],
            ['id' => 'af-b', 'name' => 'Kunde B', 'children' => []],
        ]];
        $this->knowledge['k1'] = ['id' => 'k1', 'name' => 'Handbuch', 'folder_id' => 'kf-a', 'document_count' => 4];
        $this->knowledge['k2'] = ['id' => 'k2', 'name' => 'Kurs Onboarding', 'folder_id' => 'kf-a1', 'document_count' => 0];
        $this->knowledge['kb'] = ['id' => 'kb', 'name' => 'Geheim B', 'folder_id' => 'kf-b', 'document_count' => 9];
        $this->apps['a1'] = ['id' => 'a1', 'name' => 'Lernbegleiter', 'type' => 'SIMPLE', 'folder_id' => 'af-a',
            'knowledge' => ['k1'], 'model_id' => 'm1', 'prologue' => 'Hallo', 'dialogue_number' => 3, 'desc' => 'd',
            'model_setting' => ['system' => 'Du bist nett.', 'prompt' => 'P', 'no_references_prompt' => '{question}']];
        $this->apps['w1'] = ['id' => 'w1', 'name' => 'Workflow-Bot', 'type' => 'WORK_FLOW', 'folder_id' => 'af-a',
            'default_model_setting' => ['LLM' => 'm1'], 'work_flow' => ['nodes' => [
                ['id' => 'base-node', 'type' => 'base-node', 'properties' => ['node_data' => []]],
                ['id' => 's', 'type' => 'search-knowledge-node',
                    'properties' => ['node_data' => ['knowledge_id_list' => ['k1']]]],
            ]]];
        $this->apps['ab'] = ['id' => 'ab', 'name' => 'Bot B', 'type' => 'SIMPLE', 'folder_id' => 'af-b', 'knowledge' => ['kb']];
    }

    /**
     * Successful answer.
     *
     * @param mixed $data
     * @return array
     */
    protected function ok($data): array {
        return [200, json_encode(['code' => 200, 'message' => 'ok', 'data' => $data])];
    }

    /**
     * Error answer (FredKI® sends HTTP 200 with code 500).
     *
     * @param string $message
     * @return array
     */
    protected function error(string $message): array {
        return [200, json_encode(['code' => 500, 'message' => $message, 'data' => null])];
    }

    /**
     * Detail of an agent as FredKI® returns it.
     *
     * @param array $app
     * @return array
     */
    protected function detail(array $app): array {
        if ($app['type'] === 'SIMPLE') {
            $app['knowledge_id_list'] = $app['knowledge'];
        }
        unset($app['knowledge']);
        return $app;
    }

    /** @var string body of the request being answered, as sent */
    public $lastbody = '';

    /**
     * Handles one request (used as api::$transport).
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|null $body
     * @return array [HTTP code, body]
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body): array {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $path = preg_replace('~^/admin/api/~', '', $parts['path']);
        $data = $body === null ? [] : (json_decode($body, true) ?: []);
        $this->lastbody = (string)$body;
        if ($path === 'user/login') {
            return $this->ok(['token' => 'T']);
        }
        if (!in_array('Authorization: Bearer T', $headers, true)) {
            return [401, json_encode(['code' => 1002, 'message' => 'Login expired'])];
        }
        $path = preg_replace('~^workspace/default/~', '', $path);
        if ($method === 'GET' && preg_match('~^(KNOWLEDGE|APPLICATION)/folder$~', $path, $m)) {
            return $this->ok([$this->folders[$m[1]]]);
        }
        if ($method === 'GET' && $path === 'model_list') {
            return $this->ok(['shared_model' => [], 'model' => $query['model_type'] === 'LLM'
                ? [['id' => 'm1', 'name' => 'Qwen', 'model_type' => 'LLM'],
                    ['id' => 'm2', 'name' => 'Mistral', 'model_type' => 'LLM']]
                : [['id' => 'e1', 'name' => 'bge-m3', 'model_type' => 'EMBEDDING']]]);
        }
        if ($path === 'knowledge' || strpos($path, 'knowledge/') === 0) {
            return $this->knowledge_request($method, $path, $query, $data);
        }
        if ($path === 'application' || strpos($path, 'application/') === 0) {
            return $this->agent_request($method, $path, $query, $data);
        }
        return [404, '<html>not found</html>'];
    }

    /**
     * Requests for knowledge bases.
     *
     * @param string $method
     * @param string $path
     * @param array $query
     * @param array $data
     * @return array
     */
    protected function knowledge_request(string $method, string $path, array $query, array $data): array {
        if ($method === 'GET' && $path === 'knowledge') {
            $list = array_filter($this->knowledge, fn($k) => $k['folder_id'] === $query['folder_id']);
            return $this->ok(array_values(array_map(fn($k) => $k + ['resource_type' => 'knowledge'], $list)));
        }
        if ($method === 'POST' && $path === 'knowledge/base') {
            foreach (['name', 'folder_id', 'embedding_model_id'] as $field) {
                if (empty($data[$field])) {
                    return $this->error($field . ' is required');
                }
            }
            $id = 'kn' . (++$this->n);
            $this->knowledge[$id] = ['id' => $id, 'name' => $data['name'], 'folder_id' => $data['folder_id'],
                'document_count' => 0];
            return $this->ok([$this->knowledge[$id], $id]);
        }
        if ($method === 'DELETE' && preg_match('~^knowledge/(\w+)$~', $path, $m)) {
            unset($this->knowledge[$m[1]]);
            return $this->ok(true);
        }
        return [404, '<html>not found</html>'];
    }

    /**
     * Requests for agents.
     *
     * @param string $method
     * @param string $path
     * @param array $query
     * @param array $data
     * @return array
     */
    protected function agent_request(string $method, string $path, array $query, array $data): array {
        if ($method === 'GET' && $path === 'application') {
            $list = array_filter($this->apps, fn($a) => $a['folder_id'] === $query['folder_id']);
            return $this->ok(array_values(array_map(fn($a) => ['id' => $a['id'], 'name' => $a['name'], 'type' => $a['type'],
                'folder_id' => $a['folder_id'], 'resource_type' => 'application'], $list)));
        }
        if ($method === 'POST' && $path === 'application') {
            // Like FredKI®: settings of the model must be an object, never a list.
            if (preg_match('~"model_params_setting":\[~', $this->lastbody)) {
                return [400, json_encode(['code' => 400,
                    'message' => 'Model parameters:Expected a dictionary of items but got type "list".'])];
            }
            if (empty($data['model_setting']) || !isset($data['knowledge_setting']['top_n'])) {
                return $this->error('invalid');
            }
            $id = 'ap' . (++$this->n);
            $this->apps[$id] = ['id' => $id, 'name' => $data['name'], 'type' => 'SIMPLE', 'folder_id' => $data['folder_id'],
                'knowledge' => $data['knowledge_id_list'], 'model_id' => $data['model_id'],
                'model_setting' => $data['model_setting'], 'prologue' => $data['prologue'],
                'dialogue_number' => $data['dialogue_number'], 'desc' => $data['desc']];
            return $this->ok($this->detail($this->apps[$id]));
        }
        if (!preg_match('~^application/(\w+)(?:/(.*))?$~', $path, $m) || !isset($this->apps[$m[1]])) {
            return $this->error('Application does not exist');
        }
        $id = $m[1];
        $rest = $m[2] ?? '';
        if ($rest === '' && $method === 'GET') {
            return $this->ok($this->detail($this->apps[$id]));
        }
        if ($rest === '' && $method === 'DELETE') {
            unset($this->apps[$id]);
            return $this->ok(true);
        }
        if ($rest === '' && $method === 'PUT') {
            $fields = ['name', 'desc', 'prologue', 'model_id', 'dialogue_number', 'model_setting', 'work_flow',
                'default_model_setting'];
            foreach (array_intersect_key($data, array_flip($fields)) as $key => $value) {
                $this->apps[$id][$key] = $value;
            }
            if ($this->apps[$id]['type'] === 'SIMPLE' && array_diff(array_keys($data), ['name', 'desc', 'prologue'])) {
                // Like FredKI®: the knowledge bases are replaced by the list sent (none if no list was sent).
                $this->apps[$id]['knowledge'] = $data['knowledge_id_list'] ?? [];
            }
            return $this->ok($this->detail($this->apps[$id]));
        }
        if ($rest === 'publish') {
            if (empty($data['publish_name'])) {
                return $this->error('publish_name is required');
            }
            $this->published[] = $id;
            return $this->ok(true);
        }
        if ($rest === 'application_key' && $method === 'POST') {
            $key = 'key' . (++$this->n);
            $this->keys[$key] = $id;
            return $this->ok(['id' => $key, 'secret_key' => 'agent-' . md5($key)]);
        }
        if ($rest === 'enable_api_key') {
            $this->apps[$id]['enable_api_key'] = !empty($data['enable_api_key']);
            return $this->ok(['enable_api_key' => $this->apps[$id]['enable_api_key']]);
        }
        if ($rest === 'access_token' && $method === 'GET') {
            return $this->ok(['enable_api_key' => !empty($this->apps[$id]['enable_api_key'])]);
        }
        if ($method === 'DELETE' && preg_match('~^application_key/(\w+)$~', $rest, $k)) {
            unset($this->keys[$k[1]]);
            return $this->ok(true);
        }
        return [404, '<html>not found</html>'];
    }
}
