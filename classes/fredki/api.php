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

namespace local_fredkicommander\fredki;

use moodle_exception;

/**
 * Talks to the administration API of FredKI® with the service account of this Moodle site.
 *
 * Everything this class returns or changes is limited to the area (Bereich) of the site: the configured
 * folder in FredKI® and its subfolders, both for knowledge bases and for agents. Without a folder the
 * whole workspace is the area.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /** Folder tree of knowledge bases. */
    const KNOWLEDGE = 'KNOWLEDGE';
    /** Folder tree of agents (applications). */
    const AGENTS = 'APPLICATION';

    /** Node type of the knowledge search in a workflow agent. */
    const SEARCHNODE = 'search-knowledge-node';

    /** Type of the AI chat nodes in a workflow. */
    const CHATNODE = 'ai-chat-node';

    /** Type of the start node of a workflow (holds the opening message). */
    const BASENODE = 'base-node';

    /** @var api|null one instance per request */
    protected static $instance = null;

    /** @var string|null login token of the service account */
    protected $token = null;

    /** @var array cache of GET requests in this request */
    protected $cache = [];

    /** @var array Raw JSON answers of GET requests (url => text), to keep {} and [] apart when sending back. */
    protected $raw = [];

    /** @var callable|null replaces the HTTP transport (unit tests) */
    public static $transport = null;

    /** @var array settings that replace the saved ones (check of the connection before saving) */
    protected static $override = [];

    /**
     * A setting of the plugin, or the value being checked.
     *
     * @param string $name
     * @return mixed
     */
    protected static function cfg(string $name) {
        if (array_key_exists($name, self::$override)) {
            return self::$override[$name];
        }
        return get_config('local_fredkicommander', $name);
    }

    /**
     * Uses other settings (e.g. those typed into the settings form but not saved yet) until reset.
     *
     * @param array $settings name => value
     */
    public static function use_settings(array $settings): void {
        self::$override = $settings;
        self::$instance = null;
    }

    /**
     * Folder names of the workspace: name => ['knowledge' => bool, 'agents' => bool].
     *
     * Used to choose the area in the settings.
     *
     * @return array
     */
    public function folder_names(): array {
        $names = [];
        foreach ([self::KNOWLEDGE => 'knowledge', self::AGENTS => 'agents'] as $source => $key) {
            $tree = $this->request('GET', $this->ws($source . '/folder'));
            $walk = function (array $nodes, int $depth) use (&$walk, &$names, $key) {
                foreach ($nodes as $node) {
                    if (!is_array($node)) {
                        continue;
                    }
                    $name = trim((string)($node['name'] ?? ''));
                    if ($depth > 0 && $name !== '') {
                        $names[$name] = ($names[$name] ?? ['knowledge' => false, 'agents' => false]);
                        $names[$name][$key] = true;
                    }
                    $walk($node['children'] ?? [], $depth + 1);
                }
            };
            $walk(is_array($tree) ? $tree : [], 0);
        }
        uksort($names, 'strnatcasecmp');
        return $names;
    }

    /**
     * The instance for this request.
     *
     * @return api
     */
    public static function get(): api {
        if (self::$instance === null) {
            self::$instance = new api();
        }
        return self::$instance;
    }

    /**
     * Forgets the instance (unit tests, new settings).
     */
    public static function reset(): void {
        self::$instance = null;
        self::$override = [];
    }

    /**
     * Whether URL, user and password of the service account are set.
     *
     * @return bool
     */
    public static function configured(): bool {
        return self::baseurl() !== '' && trim((string)self::cfg('fredkiuser')) !== ''
            && (string)self::cfg('fredkipassword') !== '';
    }

    /**
     * Base URL of FredKI® without trailing slash, e.g. https://fredki.example.com.
     *
     * @return string
     */
    public static function baseurl(): string {
        $url = rtrim(trim((string)self::cfg('fredkiurl')), '/');
        // People often paste the address of the admin page.
        return (string)preg_replace('~/(admin|chat)(/.*)?$~', '', $url);
    }

    /**
     * Workspace (the free edition has only "default").
     *
     * @return string
     */
    public static function workspace(): string {
        $workspace = trim((string)self::cfg('fredkiworkspace'));
        return $workspace !== '' ? $workspace : 'default';
    }

    /**
     * URL of the admin API.
     *
     * @param string $path path after /admin/api/
     * @return string
     */
    protected function url(string $path): string {
        $admin = trim((string)self::cfg('fredkiadminpath'), '/ ');
        return self::baseurl() . '/' . ($admin !== '' ? $admin : 'admin') . '/api/' . ltrim($path, '/');
    }

    /**
     * Path inside the workspace.
     *
     * @param string $path
     * @return string
     */
    protected function ws(string $path): string {
        return 'workspace/' . rawurlencode(self::workspace()) . '/' . ltrim($path, '/');
    }

    /**
     * Chat completions endpoint of an agent (for the FredKI® plugins in Moodle).
     *
     * @param string $agentid
     * @return string
     */
    public static function agent_endpoint(string $agentid): string {
        $chat = trim((string)self::cfg('fredkichatpath'), '/ ');
        return self::baseurl() . '/' . ($chat !== '' ? $chat : 'chat') . '/api/' . rawurlencode($agentid) . '/chat/completions';
    }

    // HTTP.

    /**
     * Sends a request and returns "data" of the answer.
     *
     * @param string $method GET, POST, PUT or DELETE
     * @param string $path path after /admin/api/
     * @param array|null $body JSON body
     * @param array $query query parameters
     * @param bool $auth send the login token
     * @return mixed
     */
    public function request(string $method, string $path, ?array $body = null, array $query = [], bool $auth = true) {
        if (!self::configured()) {
            throw new moodle_exception('fredkinotconfigured', 'local_fredkicommander');
        }
        $url = $this->url($path);
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&');
        }
        if ($method === 'GET' && $auth && array_key_exists($url, $this->cache)) {
            return $this->cache[$url];
        }
        if ($method !== 'GET') {
            $this->cache = []; // Something changes: look everything up again.
            $this->raw = [];
        }
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'Accept-Language: en-US'];
        if ($auth) {
            $headers[] = 'Authorization: Bearer ' . $this->token();
        }
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$code, $response] = $this->send($method, $url, $headers, $json);
        $data = json_decode($response, true);
        if ($auth && ($code === 401 || (is_array($data) && (int)($data['code'] ?? 0) === 1002))) {
            // Login expired: log in again once.
            $this->token = null;
            $headers[count($headers) - 1] = 'Authorization: Bearer ' . $this->token();
            [$code, $response] = $this->send($method, $url, $headers, $json);
            $data = json_decode($response, true);
        }
        if (!is_array($data) || !array_key_exists('code', $data)) {
            if (preg_match('~^\s*<~', $response)) {
                throw new moodle_exception('fredkihtml', 'local_fredkicommander', '', self::baseurl());
            }
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', 'HTTP ' . $code . ' ' .
                \core_text::substr(trim(strip_tags($response)), 0, 200));
        }
        if ($code >= 400 || (int)$data['code'] !== 200) {
            $message = is_string($data['message'] ?? null) ? $data['message'] : '';
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', trim('HTTP ' . $code . ' ' .
                \core_text::substr(trim(strip_tags($message)), 0, 300)));
        }
        if ($method === 'GET' && $auth) {
            $this->cache[$url] = $data['data'] ?? null;
            $this->raw[$url] = $response;
        }
        return $data['data'] ?? null;
    }

    /**
     * Sends the HTTP request.
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|null $body
     * @return array [HTTP code, response]
     */
    protected function send(string $method, string $url, array $headers, ?string $body): array {
        if (self::$transport) {
            return (self::$transport)($method, $url, $headers, $body);
        }
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $timeout = max(10, (int)self::cfg('timeout') ?: 180);
        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => min(120, $timeout), 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $curl->setHeader($headers);
        switch ($method) {
            case 'GET':
                $response = $curl->get($url);
                break;
            case 'POST':
                $response = $curl->post($url, (string)$body);
                break;
            case 'PUT':
                // Not curl::put(): it replaces CURLOPT_POSTFIELDS with its own (empty) parameters, so FredKI® got no data.
                $response = $curl->post($url, (string)$body, ['CURLOPT_CUSTOMREQUEST' => 'PUT']);
                break;
            case 'DELETE':
                $response = $curl->delete($url, [], ['CURLOPT_POSTFIELDS' => (string)$body]);
                break;
            default:
                throw new \coding_exception('Unknown method ' . $method);
        }
        $info = $curl->get_info();
        if ($curl->get_errno()) {
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', $curl->error);
        }
        return [(int)($info['http_code'] ?? 0), (string)$response];
    }

    /**
     * A fresh login token and the user name of the service account (for the FredKI® course data activity).
     *
     * @return array ['user' => string, 'password' => string, 'token' => string]
     */
    public function service_login(): array {
        $this->token = null;
        return ['user' => trim((string)self::cfg('fredkiuser')), 'password' => (string)self::cfg('fredkipassword'),
            'token' => $this->token()];
    }

    /**
     * Login token of the service account.
     *
     * @return string
     */
    protected function token(): string {
        if ($this->token === null) {
            $data = $this->request('POST', 'user/login', [
                'username' => trim((string)self::cfg('fredkiuser')),
                'password' => (string)self::cfg('fredkipassword'),
            ], [], false);
            if (!is_array($data) || empty($data['token'])) {
                throw new moodle_exception('fredkiloginfailed', 'local_fredkicommander');
            }
            $this->token = (string)$data['token'];
        }
        return $this->token;
    }

    // Area.

    /**
     * Folders of the area in one tree: id => ['id', 'name', 'path', 'parent'].
     *
     * @param string $source self::KNOWLEDGE or self::AGENTS
     * @return array
     */
    public function folders(string $source): array {
        $tree = $this->request('GET', $this->ws($source . '/folder'));
        $tree = is_array($tree) ? $tree : [];
        $name = trim((string)self::cfg('fredkifolder'));
        $root = null;
        if ($name === '') {
            $root = $tree[0] ?? null;
        } else {
            $root = $this->find_folder($tree, $name);
        }
        if (!$root) {
            throw new moodle_exception('fredkifoldermissing', 'local_fredkicommander', '', (object)[
                'folder' => $name, 'tree' => $source === self::KNOWLEDGE ? 'Knowledge' : 'Agents']);
        }
        $folders = [];
        $walk = function (array $node, string $path, string $parent) use (&$walk, &$folders) {
            $id = (string)($node['id'] ?? '');
            if ($id === '') {
                return;
            }
            $folders[$id] = ['id' => $id, 'name' => (string)($node['name'] ?? ''), 'path' => $path, 'parent' => $parent];
            foreach (($node['children'] ?? []) as $child) {
                if (is_array($child)) {
                    $walk($child, $path . ' / ' . (string)($child['name'] ?? ''), $id);
                }
            }
        };
        $walk($root, (string)($root['name'] ?? ''), '');
        return $folders;
    }

    /**
     * Finds a folder by name (first match, breadth first, the root itself is skipped).
     *
     * @param array $tree
     * @param string $name
     * @return array|null
     */
    protected function find_folder(array $tree, string $name): ?array {
        $queue = [];
        foreach ($tree as $root) {
            foreach (($root['children'] ?? []) as $child) {
                $queue[] = $child;
            }
        }
        $wanted = \core_text::strtolower($name);
        while ($queue) {
            $node = array_shift($queue);
            if (!is_array($node)) {
                continue;
            }
            if (\core_text::strtolower(trim((string)($node['name'] ?? ''))) === $wanted) {
                return $node;
            }
            foreach (($node['children'] ?? []) as $child) {
                $queue[] = $child;
            }
        }
        return null;
    }

    /**
     * The top folder of the area, for new knowledge bases and agents.
     *
     * @param string $source
     * @param string $folderid a subfolder of the area (optional)
     * @return string
     */
    public function target_folder(string $source, string $folderid = ''): string {
        $folders = $this->folders($source);
        if ($folderid !== '') {
            if (!isset($folders[$folderid])) {
                throw new moodle_exception('fredkioutsidearea', 'local_fredkicommander', '', s($folderid));
            }
            return $folderid;
        }
        return (string)array_key_first($folders);
    }

    /**
     * All knowledge bases of the area.
     *
     * @return array id => record from FredKI® plus "path"
     */
    public function knowledge_bases(): array {
        $list = [];
        foreach ($this->folders(self::KNOWLEDGE) as $folder) {
            $items = $this->request('GET', $this->ws('knowledge'), null, ['folder_id' => $folder['id']]);
            foreach (is_array($items) ? $items : [] as $item) {
                if (!is_array($item) || ($item['resource_type'] ?? 'knowledge') !== 'knowledge' || empty($item['id'])) {
                    continue;
                }
                if ((string)($item['folder_id'] ?? $folder['id']) !== $folder['id']) {
                    continue;
                }
                $item['path'] = $folder['path'];
                $list[(string)$item['id']] = $item;
            }
        }
        return $list;
    }

    /**
     * All agents of the area.
     *
     * @return array id => record from FredKI® plus "path"
     */
    public function agents(): array {
        $list = [];
        foreach ($this->folders(self::AGENTS) as $folder) {
            $items = $this->request('GET', $this->ws('application'), null, ['folder_id' => $folder['id']]);
            foreach (is_array($items) ? $items : [] as $item) {
                if (!is_array($item) || ($item['resource_type'] ?? 'application') !== 'application' || empty($item['id'])) {
                    continue;
                }
                if ((string)($item['folder_id'] ?? $folder['id']) !== $folder['id']) {
                    continue;
                }
                $item['path'] = $folder['path'];
                $list[(string)$item['id']] = $item;
            }
        }
        return $list;
    }

    /**
     * One knowledge base of the area.
     *
     * @param string $id
     * @return array
     */
    public function knowledge(string $id): array {
        $all = $this->knowledge_bases();
        if (!isset($all[$id])) {
            throw new moodle_exception('fredkiknowledgenotfound', 'local_fredkicommander', '', s($id));
        }
        return $all[$id];
    }

    /**
     * Full settings of one agent of the area.
     *
     * @param string $id
     * @return array
     */
    public function agent(string $id): array {
        $all = $this->agents();
        if (!isset($all[$id])) {
            throw new moodle_exception('fredkiagentnotfound', 'local_fredkicommander', '', s($id));
        }
        $detail = $this->request('GET', $this->ws('application/' . rawurlencode($id)));
        if (!is_array($detail)) {
            throw new moodle_exception('fredkiagentnotfound', 'local_fredkicommander', '', s($id));
        }
        $detail['path'] = $all[$id]['path'];
        return $detail;
    }

    /**
     * Models of FredKI®.
     *
     * @param string $type LLM or EMBEDDING
     * @return array
     */
    public function models(string $type): array {
        // The list the agent settings of FredKI® use: own and shared models of the workspace.
        $data = $this->request('GET', $this->ws('model_list'), null, ['model_type' => $type]);
        $items = is_array($data) && (isset($data['model']) || isset($data['shared_model']))
            ? array_merge((array)($data['model'] ?? []), (array)($data['shared_model'] ?? []))
            : (is_array($data) ? $data : []);
        $list = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && !empty($item['id']) && ($item['model_type'] ?? $type) === $type) {
                $list[(string)$item['id']] = $item;
            }
        }
        return $list;
    }

    /**
     * Finds a model by id or name.
     *
     * @param string $type LLM or EMBEDDING
     * @param string $wanted id or name, empty = default
     * @return string id
     */
    public function model_id(string $type, string $wanted): string {
        $models = $this->models($type);
        if (!$models) {
            throw new moodle_exception('fredkinomodel', 'local_fredkicommander', '', $type);
        }
        $wanted = trim($wanted);
        if ($wanted === '') {
            $setting = $type === 'EMBEDDING' ? 'fredkiembedding' : 'fredkillm';
            $wanted = trim((string)self::cfg($setting));
        }
        if ($wanted === '') {
            return (string)array_key_first($models);
        }
        if (isset($models[$wanted])) {
            return $wanted;
        }
        $lower = \core_text::strtolower($wanted);
        foreach ($models as $id => $model) {
            foreach (['name', 'model_name'] as $field) {
                if (\core_text::strtolower(trim((string)($model[$field] ?? ''))) === $lower) {
                    return (string)$id;
                }
            }
        }
        throw new moodle_exception('fredkimodelnotfound', 'local_fredkicommander', '', s($wanted));
    }

    // Knowledge of an agent.

    /**
     * Knowledge base ids linked to an agent.
     *
     * Simple agents keep them in a list. Workflow agents keep them in their knowledge search node; only agents
     * with exactly one such node can be changed (otherwise it is not clear where a knowledge base belongs).
     *
     * @param array $agent detail of the agent
     * @return string[]
     */
    public static function linked(array $agent): array {
        if (($agent['type'] ?? 'SIMPLE') === 'SIMPLE') {
            return array_values(array_unique(array_map('strval', $agent['knowledge_id_list'] ?? [])));
        }
        $ids = [];
        foreach (self::search_nodes($agent['work_flow'] ?? []) as $node) {
            $data = $node['properties']['node_data'] ?? [];
            foreach (array_merge($data['no_permission_knowledge_id_list'] ?? [], $data['knowledge_id_list'] ?? []) as $id) {
                $ids[] = (string)$id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Nodes of one type in a workflow (also inside loops).
     *
     * @param mixed $workflow
     * @param string $type node type, e.g. self::CHATNODE
     * @return array
     */
    public static function nodes_of_type($workflow, string $type): array {
        $found = [];
        foreach ((is_array($workflow) ? ($workflow['nodes'] ?? []) : []) as $node) {
            if (!is_array($node)) {
                continue;
            }
            if (($node['type'] ?? '') === $type) {
                $found[] = $node;
            }
            if (($node['type'] ?? '') === 'loop-node') {
                $found = array_merge($found, self::nodes_of_type($node['properties']['node_data']['loop_body'] ?? [], $type));
            }
        }
        return $found;
    }

    /**
     * Name of a workflow node as shown in FredKI®.
     *
     * @param array $node
     * @return string
     */
    public static function node_name(array $node): string {
        return (string)($node['properties']['stepName'] ?? $node['properties']['node_data']['name'] ?? $node['id'] ?? '');
    }

    /**
     * Knowledge search nodes of a workflow (also inside loops).
     *
     * @param mixed $workflow
     * @return array
     */
    public static function search_nodes($workflow): array {
        $found = [];
        foreach ((is_array($workflow) ? ($workflow['nodes'] ?? []) : []) as $node) {
            if (!is_array($node)) {
                continue;
            }
            if (($node['type'] ?? '') === self::SEARCHNODE) {
                $found[] = $node;
            }
            if (($node['type'] ?? '') === 'loop-node') {
                $found = array_merge($found, self::search_nodes($node['properties']['node_data']['loop_body'] ?? []));
            }
        }
        return $found;
    }

    /**
     * Sets the knowledge bases of an agent and publishes it.
     *
     * @param string $agentid
     * @param string[] $ids complete new list
     */
    public function set_linked(string $agentid, array $ids): void {
        $agent = $this->agent($agentid);
        $ids = array_values(array_unique(array_map('strval', $ids)));
        if (($agent['type'] ?? 'SIMPLE') === 'SIMPLE') {
            $this->request('PUT', $this->ws('application/' . rawurlencode($agentid)), ['knowledge_id_list' => $ids]);
        } else {
            $workflow = $this->workflow_object($agentid);
            $nodes = array_values(array_filter(
                self::object_nodes($workflow),
                fn($node) => ($node->type ?? '') === self::SEARCHNODE
            ));
            if (count($nodes) !== 1) {
                throw new moodle_exception('fredkiworkflownodes', 'local_fredkicommander', '', count($nodes));
            }
            $data = self::node_data($nodes[0]);
            $data->knowledge_id_list = $ids;
            $data->no_permission_knowledge_id_list = [];
            unset($data->knowledge_list);
            $body = ['work_flow' => $workflow, 'default_model_setting' => self::model_setting_object($agent)];
            $this->request('PUT', $this->ws('application/' . rawurlencode($agentid)), $body);
        }
        $this->publish($agentid);
    }

    /**
     * Changes one value in the data of a node of a workflow agent and publishes it.
     *
     * @param string $agentid
     * @param string $nodeid
     * @param string $key
     * @param mixed $value
     */
    public function update_workflow_node(string $agentid, string $nodeid, string $key, $value): void {
        $agent = $this->agent($agentid);
        $workflow = $this->workflow_object($agentid);
        $found = false;
        foreach (self::object_nodes($workflow) as $node) {
            if ((string)($node->id ?? '') === $nodeid) {
                self::node_data($node)->$key = $value;
                $found = true;
            }
        }
        if (!$found) {
            throw new moodle_exception('fredkiworkflownochat', 'local_fredkicommander');
        }
        $this->request('PUT', $this->ws('application/' . rawurlencode($agentid)), [
            'work_flow' => $workflow,
            'default_model_setting' => self::model_setting_object($agent),
        ]);
        $this->publish($agentid);
    }

    /**
     * The workflow of an agent exactly as FredKI® sent it: objects stay objects, lists stay lists.
     *
     * json_decode() into PHP arrays cannot tell an empty object {} from an empty list [], and FredKI® refuses
     * a workflow where an object became a list. So changes to a workflow are made on this object tree, and
     * places that an earlier version of this plugin broke are repaired on the way.
     *
     * @param string $agentid
     * @return \stdClass
     */
    public function workflow_object(string $agentid): \stdClass {
        $this->agent($agentid);
        $url = $this->url($this->ws('application/' . rawurlencode($agentid)));
        $data = json_decode($this->raw[$url] ?? 'null');
        $workflow = $data->data->work_flow ?? null;
        if (!$workflow instanceof \stdClass) {
            throw new moodle_exception('fredkiagentnotfound', 'local_fredkicommander', '', s($agentid));
        }
        return self::repair_workflow($workflow);
    }

    /**
     * Turns empty lists back into objects where FredKI® expects an object (edge and node properties, node config
     * and node data), also inside loops.
     *
     * @param \stdClass $workflow
     * @return \stdClass
     */
    public static function repair_workflow(\stdClass $workflow): \stdClass {
        foreach (['nodes', 'edges'] as $part) {
            foreach ((is_array($workflow->$part ?? null) ? $workflow->$part : []) as $item) {
                if (!$item instanceof \stdClass) {
                    continue;
                }
                if (($item->properties ?? null) === []) {
                    $item->properties = new \stdClass();
                }
                if (!($item->properties ?? null) instanceof \stdClass) {
                    continue;
                }
                foreach (['config', 'node_data'] as $key) {
                    if (($item->properties->$key ?? null) === []) {
                        $item->properties->$key = new \stdClass();
                    }
                }
                $loop = $item->properties->node_data->loop_body ?? null;
                if ($loop instanceof \stdClass) {
                    self::repair_workflow($loop);
                }
            }
        }
        return $workflow;
    }

    /**
     * All nodes of a workflow object (also inside loops); changes to them change the workflow.
     *
     * @param \stdClass $workflow
     * @return \stdClass[]
     */
    public static function object_nodes(\stdClass $workflow): array {
        $found = [];
        foreach ((is_array($workflow->nodes ?? null) ? $workflow->nodes : []) as $node) {
            if (!$node instanceof \stdClass) {
                continue;
            }
            $found[] = $node;
            $loop = $node->properties->node_data->loop_body ?? null;
            if (($node->type ?? '') === 'loop-node' && $loop instanceof \stdClass) {
                $found = array_merge($found, self::object_nodes($loop));
            }
        }
        return $found;
    }

    /**
     * The data of a workflow node as an object (created if missing).
     *
     * @param \stdClass $node
     * @return \stdClass
     */
    public static function node_data(\stdClass $node): \stdClass {
        if (!($node->properties ?? null) instanceof \stdClass) {
            $node->properties = new \stdClass();
        }
        if (!($node->properties->node_data ?? null) instanceof \stdClass) {
            $node->properties->node_data = new \stdClass();
        }
        return $node->properties->node_data;
    }

    /**
     * Changes settings of an agent and publishes it.
     *
     * Simple agents lose their knowledge bases if a change is sent without the list, so the list is always sent.
     *
     * @param string $agentid
     * @param array $changes
     */
    public function update_agent(string $agentid, array $changes): void {
        $agent = $this->agent($agentid);
        if (($agent['type'] ?? 'SIMPLE') === 'SIMPLE' && array_diff(array_keys($changes), ['name', 'desc', 'prologue'])) {
            $changes['knowledge_id_list'] = self::linked($agent);
        }
        $this->request('PUT', $this->ws('application/' . rawurlencode($agentid)), $changes);
        $this->publish($agentid);
    }

    /**
     * The default model setting of a workflow agent as it must be sent back.
     *
     * FredKI® expects an object here. An empty object comes back from json_decode() as an empty PHP array and would be
     * sent as a list ("[]"), which newer FredKI® versions refuse.
     *
     * @param array $agent
     * @return array|\stdClass
     */
    public static function model_setting_object(array $agent) {
        $setting = is_array($agent['default_model_setting'] ?? null) ? $agent['default_model_setting'] : [];
        return ($setting === [] || array_is_list($setting)) ? new \stdClass() : $setting;
    }

    /**
     * Publishes an agent, so chats use the new settings (if switched on).
     *
     * @param string $agentid
     */
    public function publish(string $agentid): void {
        if (!self::cfg('fredkipublish')) {
            return;
        }
        $this->request('PUT', $this->ws('application/' . rawurlencode($agentid) . '/publish'), [
            'publish_name' => 'FredKI® Commander ' . userdate(time(), '%Y-%m-%d %H:%M'),
            'publish_desc' => get_string('fredkipublishdesc', 'local_fredkicommander'),
        ]);
    }

    // Create and delete.

    /**
     * Creates an empty knowledge base.
     *
     * @param string $name
     * @param string $desc
     * @param string $folderid subfolder of the area or empty
     * @param string $embedding embedding model (id or name) or empty
     * @return array record of the new knowledge base
     */
    public function create_knowledge(string $name, string $desc, string $folderid = '', string $embedding = ''): array {
        $data = $this->request('POST', $this->ws('knowledge/base'), [
            'name' => $name,
            'desc' => $desc !== '' ? $desc : $name,
            'folder_id' => $this->target_folder(self::KNOWLEDGE, $folderid),
            'embedding_model_id' => $this->model_id('EMBEDDING', $embedding),
        ]);
        // FredKI® answers with [knowledge base, id].
        if (is_array($data) && array_is_list($data)) {
            $data = is_array($data[0] ?? null) ? $data[0] : ['id' => $data[1] ?? ''];
        }
        $id = is_array($data) ? (string)($data['id'] ?? '') : '';
        if ($id === '') {
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', 'no id');
        }
        return ['id' => $id, 'name' => $name];
    }

    /**
     * Deletes a knowledge base of the area (only used to undo creating it).
     *
     * @param string $id
     */
    public function delete_knowledge(string $id): void {
        $this->knowledge($id);
        $this->request('DELETE', $this->ws('knowledge/' . rawurlencode($id)));
    }

    /**
     * Creates a simple agent.
     *
     * @param array $settings name, desc, model, system, prologue, history, knowledge (ids), folderid
     * @return array ['id', 'name']
     */
    public function create_agent(array $settings): array {
        $name = (string)$settings['name'];
        $prompt = get_string('fredkidefaultprompt', 'local_fredkicommander');
        $body = [
            'name' => $name,
            'desc' => (string)($settings['desc'] ?? '') !== '' ? (string)$settings['desc'] : $name,
            'folder_id' => $this->target_folder(self::AGENTS, (string)($settings['folderid'] ?? '')),
            'type' => 'SIMPLE',
            'model_id' => $this->model_id('LLM', (string)($settings['model'] ?? '')),
            'dialogue_number' => max(0, min(1024, (int)($settings['history'] ?? 3))),
            'prologue' => (string)($settings['prologue'] ?? ''),
            'knowledge_id_list' => [],
            'knowledge_setting' => [
                'top_n' => 3,
                'similarity' => 0.6,
                'max_paragraph_char_number' => 5000,
                'search_mode' => 'embedding',
                'no_references_setting' => ['status' => 'ai_questioning', 'value' => '{question}'],
            ],
            'model_setting' => [
                'prompt' => $prompt,
                'system' => (string)($settings['system'] ?? ''),
                'no_references_prompt' => '{question}',
            ],
            // An object for FredKI®: an empty PHP array would be sent as a list ("[]"), which FredKI® refuses.
            'model_params_setting' => new \stdClass(),
            'problem_optimization' => false,
            'stt_model_enable' => false,
            'tts_model_enable' => false,
            'tts_type' => 'BROWSER',
        ];
        $data = $this->request('POST', $this->ws('application'), $body);
        $id = is_array($data) ? (string)($data['id'] ?? '') : '';
        if ($id === '') {
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', 'no id');
        }
        // Agents from Moodle are meant for Moodle: since FredKI® 3 they answer API keys only with this switched on.
        $this->set_api_access($id, true);
        $knowledge = array_values(array_filter(array_map('strval', $settings['knowledge'] ?? [])));
        if ($knowledge) {
            $this->set_linked($id, $knowledge);
        } else {
            $this->publish($id);
        }
        return ['id' => $id, 'name' => $name];
    }

    /**
     * Deletes an agent of the area (only used to undo creating it).
     *
     * @param string $id
     */
    public function delete_agent(string $id): void {
        $this->agent($id);
        $this->request('DELETE', $this->ws('application/' . rawurlencode($id)));
    }

    /**
     * Creates an API key for an agent and switches on the access with API keys.
     *
     * @param string $agentid
     * @return array ['id', 'secret']
     */
    public function create_api_key(string $agentid): array {
        $this->agent($agentid);
        $data = $this->request('POST', $this->ws('application/' . rawurlencode($agentid) . '/application_key'), []);
        if (!is_array($data) || empty($data['secret_key'])) {
            throw new moodle_exception('fredkierror', 'local_fredkicommander', '', 'no key');
        }
        $this->request(
            'PUT',
            $this->ws('application/' . rawurlencode($agentid) . '/enable_api_key'),
            ['enable_api_key' => true]
        );
        return ['id' => (string)($data['id'] ?? ''), 'secret' => (string)$data['secret_key']];
    }

    /**
     * The access token of an agent for its chat (the chat must be switched on for the agent).
     *
     * @param string $agentid
     * @return string '' if the chat of the agent is switched off
     */
    public function access_token(string $agentid): string {
        $data = $this->request('GET', $this->ws('application/' . rawurlencode($agentid) . '/access_token'));
        if (!is_array($data) || (array_key_exists('is_active', $data) && empty($data['is_active']))) {
            return '';
        }
        return trim((string)($data['access_token'] ?? ''));
    }

    /**
     * Whether an agent may be used with API keys (since FredKI® 3 this is off unless switched on).
     *
     * @param string $agentid
     * @return bool
     */
    public function api_access(string $agentid): bool {
        $data = $this->request('GET', $this->ws('application/' . rawurlencode($agentid) . '/access_token'));
        return is_array($data) && !empty($data['enable_api_key']);
    }

    /**
     * Switches the access with API keys of an agent on or off.
     *
     * @param string $agentid
     * @param bool $on
     */
    public function set_api_access(string $agentid, bool $on): void {
        $this->request(
            'PUT',
            $this->ws('application/' . rawurlencode($agentid) . '/enable_api_key'),
            ['enable_api_key' => $on]
        );
    }

    /**
     * Deletes an API key of an agent.
     *
     * @param string $agentid
     * @param string $keyid
     */
    public function delete_api_key(string $agentid, string $keyid): void {
        $this->agent($agentid);
        $this->request('DELETE', $this->ws('application/' . rawurlencode($agentid) . '/application_key/' .
            rawurlencode($keyid)));
    }
}
