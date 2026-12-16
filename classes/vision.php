<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_fredkicommander;

/**
 * Image understanding: an image attached in the chat is read by a vision model once.
 *
 * The vision model (e.g. Ministral 3 Vision on an own server) gets the image and writes down the visible text and
 * what the image shows. FredKI® then gets this text together with the instruction, so it can answer questions about
 * the image (e.g. a screenshot of an error message). Without a configured endpoint nothing is sent.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vision {
    /** Longest side of the image sent to the vision model, in pixels. */
    const MAXSIDE = 1600;

    /** Largest image file that is sent at all, in bytes. */
    const MAXBYTES = 12 * 1024 * 1024;

    /** Most characters of the description that are kept. */
    const MAXCHARS = 6000;

    /**
     * Whether a vision model is configured.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return self::endpoint() !== '' || self::agent_configured();
    }

    /**
     * Whether images are read by an agent in FredKI® (through FredKI® Chat, local_fredkichat).
     *
     * @return bool
     */
    public static function agent_configured(): bool {
        return trim((string)get_config('local_fredkicommander', 'visionagent')) !== ''
            && class_exists('\local_fredkichat\client') && fredki\api::configured();
    }

    /**
     * The configured endpoint; "/chat/completions" is added if it is missing.
     *
     * @return string
     */
    public static function endpoint(): string {
        $endpoint = rtrim(trim((string)get_config('local_fredkicommander', 'visionendpoint')), '/');
        if ($endpoint !== '' && !preg_match('~/chat/completions$~', $endpoint)) {
            // Only a server address without a path: OpenAI-compatible servers (Ollama, vLLM) answer under /v1.
            $path = (string)parse_url($endpoint, PHP_URL_PATH);
            $endpoint .= ($path === '' || $path === '/') ? '/v1/chat/completions' : '/chat/completions';
        }
        return $endpoint;
    }

    /**
     * What the attached image shows, read once by the vision model and kept for the session.
     *
     * @param \stored_file|null $file the attached image (default: the latest image of the user)
     * @return string the description, '' if there is no image or no vision model
     */
    public static function describe_attached(?\stored_file $file = null): string {
        global $SESSION;
        if (!self::enabled()) {
            return '';
        }
        $file = $file ?? images::attached();
        if (!$file) {
            return '';
        }
        $key = $file->get_contenthash();
        if (isset($SESSION->local_fredkicommander_vision[$key])) {
            return (string)$SESSION->local_fredkicommander_vision[$key];
        }
        $text = self::describe($file);
        // Only the latest image is attached, so one entry is enough.
        $SESSION->local_fredkicommander_vision = [$key => $text];
        return $text;
    }

    /**
     * Asks the vision model what the image shows.
     *
     * @param \stored_file $file
     * @return string
     */
    public static function describe(\stored_file $file): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        if ($file->get_filesize() > self::MAXBYTES) {
            return '';
        }
        [$content, $mimetype] = self::prepare($file);
        $prompt = self::prompt();
        if (self::endpoint() === '') {
            return self::describe_with_agent($file, $content, $mimetype, $prompt);
        }
        $body = [
            'model' => trim((string)get_config('local_fredkicommander', 'visionmodel')) ?: 'vision',
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mimetype . ';base64,' .
                        base64_encode($content)]],
                ],
            ]],
            'stream' => false,
            'temperature' => 0.1,
        ];
        $curl = new \curl();
        $timeout = max(10, (int)get_config('local_fredkicommander', 'timeout') ?: 180);
        $curl->setopt(['CURLOPT_TIMEOUT' => $timeout, 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'Accept-Language: en-US'];
        $apikey = trim((string)get_config('local_fredkicommander', 'visionapikey'));
        if ($apikey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apikey;
        }
        $curl->setHeader($headers);
        $response = (string)$curl->post(self::endpoint(), json_encode($body, JSON_UNESCAPED_SLASHES));
        $code = (int)($curl->get_info()['http_code'] ?? 0);
        $data = json_decode($response, true);
        $text = is_array($data) ? ($data['choices'][0]['message']['content'] ?? null) : null;
        if ($curl->get_errno() || $code < 200 || $code >= 300 || !is_string($text)) {
            debugging('FredKI® Commander: the vision model did not answer (HTTP ' . $code . '): ' .
                \core_text::substr(trim(strip_tags($response)), 0, 300), DEBUG_DEVELOPER);
            // The reason helps the administrator: e.g. "The URL is blocked." (port not allowed) or "HTTP 404".
            $reason = trim((string)$curl->error);
            if ($reason === '') {
                $short = \core_text::substr(trim(strip_tags($response)), 0, 120);
                $reason = 'HTTP ' . $code . ($short !== '' ? ': ' . $short : '');
            }
            throw new \moodle_exception('visionfailed', 'local_fredkicommander', '', s($reason));
        }
        // Reasoning models put their thoughts in front of the answer.
        $text = trim((string)preg_replace('~<think>.*?</think>~s', '', $text));
        return \core_text::substr($text, 0, self::MAXCHARS);
    }

    /**
     * What the image model is asked to do.
     *
     * @return string
     */
    protected static function prompt(): string {
        return 'Read this image for an assistant that helps to configure Moodle and FredKI®. First write down all ' .
            'visible text exactly as it is shown (error messages, headings, labels, buttons, values of settings). Then ' .
            'describe in a few sentences what the image shows (e.g. which page or dialog, what is marked or selected). ' .
            'Answer in the language "' . current_language() . '", at most 400 words, without an introduction.';
    }

    /**
     * Asks an agent in FredKI® that can read images (via FredKI® Chat): the image is uploaded into a new chat of
     * this agent, together with the question. FredKI® uses its own image model for it.
     *
     * @param \stored_file $file
     * @param string $content image as it is sent
     * @param string $mimetype
     * @param string $prompt
     * @return string
     */
    protected static function describe_with_agent(
        \stored_file $file,
        string $content,
        string $mimetype,
        string $prompt
    ): string {
        if (!self::agent_configured()) {
            return '';
        }
        $api = fredki\api::get();
        $wanted = trim((string)get_config('local_fredkicommander', 'visionagent'));
        $lower = \core_text::strtolower($wanted);
        $agentid = '';
        foreach ($api->agents() as $id => $agent) {
            if ((string)$id === $wanted || \core_text::strtolower(trim((string)($agent['name'] ?? ''))) === $lower) {
                $agentid = (string)$id;
                break;
            }
        }
        if ($agentid === '') {
            $reason = get_string('visionagentmissing', 'local_fredkicommander', s($wanted));
            throw new \moodle_exception('visionfailed', 'local_fredkicommander', '', $reason);
        }
        $token = $api->access_token($agentid);
        if ($token === '') {
            $reason = get_string('visionagentnoaccess', 'local_fredkicommander', s($wanted));
            throw new \moodle_exception('visionfailed', 'local_fredkicommander', '', $reason);
        }
        $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $extension = $extensions[$mimetype] ?? 'png';
        $path = make_request_directory() . '/image.' . $extension;
        file_put_contents($path, $content);
        $text = '';
        $client = new \local_fredkichat\client(fredki\api::baseurl(), $token);
        $state = $client->open_session();
        $client->stream_message($state['bearer'], $state['chatid'], $prompt, function ($chunk) use (&$text): void {
            $text .= (string)$chunk;
        }, function (): void {
        }, [['path' => $path, 'name' => pathinfo($file->get_filename(), PATHINFO_FILENAME) . '.' . $extension,
            'mimetype' => $mimetype]]);
        $text = trim((string)preg_replace('~<think>.*?</think>~s', '', $text));
        if ($text === '') {
            $reason = get_string('visionagentempty', 'local_fredkicommander', s($wanted));
            throw new \moodle_exception('visionfailed', 'local_fredkicommander', '', $reason);
        }
        return \core_text::substr($text, 0, self::MAXCHARS);
    }

    /**
     * The image as it is sent: large images are made smaller first.
     *
     * @param \stored_file $file
     * @return array [content, mimetype]
     */
    protected static function prepare(\stored_file $file): array {
        global $CFG;
        $content = $file->get_content();
        $mimetype = $file->get_mimetype();
        $info = $file->get_imageinfo();
        if ($info && max((int)$info['width'], (int)$info['height']) > self::MAXSIDE) {
            require_once($CFG->libdir . '/gdlib.php');
            $scale = self::MAXSIDE / max((int)$info['width'], (int)$info['height']);
            $small = generate_image_thumbnail_from_string(
                $content,
                (int)round($info['width'] * $scale),
                (int)round($info['height'] * $scale)
            );
            if ($small !== false) {
                return [$small, 'image/png'];
            }
        }
        return [$content, $mimetype];
    }
}
