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

use moodle_exception;

/**
 * Images for courses: an image attached in the chat or an image found in the free image search (Openverse).
 *
 * The attached image is kept in the user's own file area of this plugin (only the latest one). Found images are
 * remembered in the session, so that FredKI® can only use images that the search really returned.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class images {
    /** File types that can be used as images (no SVG: it could contain scripts). */
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** Largest image in bytes. */
    const MAXBYTES = 10 * 1024 * 1024;

    /** File area of the attached image (user context). */
    const AREA = 'chatimage';

    /** Openverse API (free licensed images, no account needed). */
    const OPENVERSE = 'https://api.openverse.org/v1/images/';

    /** Licenses without the duty to name the author. */
    const FREE_LICENSES = ['cc0', 'pdm'];

    /** @var array|null search results for tests: query => list of results as the API returns them */
    public static $testresults = null;

    /**
     * Whether a file name is an image this plugin accepts.
     *
     * @param string $filename
     * @return bool
     */
    public static function is_image(string $filename): bool {
        return in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * Keeps an uploaded image as the attached image of the current user (replaces the one before).
     *
     * @param string $path temporary path
     * @param string $filename original name
     * @return \stored_file
     */
    public static function store_upload(string $path, string $filename): \stored_file {
        global $USER;
        if (!self::is_image($filename)) {
            throw new moodle_exception('imagetype', 'local_fredkicommander', '', implode(', ', self::EXTENSIONS));
        }
        if (!is_readable($path) || filesize($path) > self::MAXBYTES) {
            throw new moodle_exception('documenttoolarge', 'local_fredkicommander', '', display_size(self::MAXBYTES));
        }
        self::check_content((string)file_get_contents($path));
        $context = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'local_fredkicommander', self::AREA);
        return $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'local_fredkicommander',
            'filearea' => self::AREA,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => clean_param($filename, PARAM_FILE) ?: 'image.jpg',
            'userid' => $USER->id,
        ], $path);
    }

    /**
     * The image attached by the current user, if any.
     *
     * @return \stored_file|null
     */
    public static function attached(): ?\stored_file {
        global $USER;
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'local_fredkicommander',
            self::AREA,
            0,
            'id DESC',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Whether the image search is switched on by the administrator.
     *
     * @return bool
     */
    public static function search_enabled(): bool {
        return (bool)get_config('local_fredkicommander', 'imagesearch');
    }

    /**
     * Searches free images. Only the search words are sent to Openverse, no data of users.
     *
     * @param string $query search words (English works best)
     * @param bool $freeonly only images that can be used without naming the author (CC0, public domain)
     * @param int $count number of images
     * @return array list of images [ref, title, creator, license, needs_credit, width, height, thumbnail]
     */
    public static function search(string $query, bool $freeonly, int $count): array {
        global $CFG, $SESSION;
        $query = trim(\core_text::substr($query, 0, 100));
        if ($query === '') {
            throw new moodle_exception('missingarg', 'local_fredkicommander', '', 'query');
        }
        $count = max(1, min(8, $count));
        $params = ['q' => $query, 'page_size' => $count, 'mature' => 'false'];
        if ($freeonly) {
            $params['license'] = implode(',', self::FREE_LICENSES);
        } else {
            $params['license_type'] = 'commercial,modification';
        }
        if (self::$testresults !== null) {
            $items = self::$testresults[$query] ?? [];
        } else {
            require_once($CFG->libdir . '/filelib.php');
            $curl = new \curl();
            $curl->setHeader(['Accept: application/json']);
            $curl->setopt(['CURLOPT_USERAGENT' => 'Moodle local_fredkicommander', 'CURLOPT_TIMEOUT' => 20,
                'CURLOPT_CONNECTTIMEOUT' => 10]);
            $body = $curl->get(self::OPENVERSE, $params);
            $info = $curl->get_info();
            if ($curl->get_errno() || (int)($info['http_code'] ?? 0) !== 200) {
                $code = (int)($info['http_code'] ?? 0);
                $error = trim((string)$curl->error);
                if ($error !== '') {
                    // Includes "The URL is blocked." from the Moodle HTTP security settings (no HTTP code then).
                    $reason = $error;
                } else if ($code) {
                    $detail = json_decode((string)$body, true);
                    $detail = is_array($detail) ? (string)($detail['detail'] ?? '') : '';
                    $reason = 'HTTP ' . $code . ($detail !== '' ? ': ' . shorten_text(clean_param($detail, PARAM_TEXT), 120) : '');
                } else {
                    $reason = 'no connection';
                }
                throw new moodle_exception('imagesearchfailed', 'local_fredkicommander', '', $reason);
            }
            $data = json_decode((string)$body, true);
            $items = is_array($data['results'] ?? null) ? $data['results'] : [];
        }
        if (!isset($SESSION->local_fredkicommander_images) || !is_array($SESSION->local_fredkicommander_images)) {
            $SESSION->local_fredkicommander_images = [];
        }
        $found = [];
        foreach (array_slice($items, 0, $count) as $item) {
            if (empty($item['id']) || empty($item['url'])) {
                continue;
            }
            $ref = 'openverse:' . clean_param((string)$item['id'], PARAM_ALPHANUMEXT);
            $license = strtolower((string)($item['license'] ?? ''));
            $version = clean_param((string)($item['license_version'] ?? ''), PARAM_TEXT);
            $image = [
                'url' => (string)$item['url'],
                'title' => shorten_text(clean_param((string)($item['title'] ?? ''), PARAM_TEXT), 120),
                'creator' => shorten_text(clean_param((string)($item['creator'] ?? ''), PARAM_TEXT), 80),
                'license' => trim(strtoupper($license) . ' ' . $version),
                'licenseurl' => clean_param((string)($item['license_url'] ?? ''), PARAM_URL),
                'source' => clean_param((string)($item['foreign_landing_url'] ?? ''), PARAM_URL),
                'needs_credit' => !in_array($license, self::FREE_LICENSES, true),
            ];
            $SESSION->local_fredkicommander_images[$ref] = $image;
            $found[] = ['ref' => $ref, 'title' => $image['title'], 'creator' => $image['creator'],
                'license' => $image['license'], 'needs_credit' => $image['needs_credit'],
                'width' => (int)($item['width'] ?? 0), 'height' => (int)($item['height'] ?? 0)];
        }
        // Keep the session small.
        $SESSION->local_fredkicommander_images = array_slice($SESSION->local_fredkicommander_images, -40, null, true);
        return $found;
    }

    /**
     * Describes an image reference without loading it (for previews).
     *
     * @param string $ref "attached" or a reference from search()
     * @return array [name, needs_credit, credit (HTML)]
     */
    public static function describe(string $ref): array {
        global $SESSION;
        $ref = trim($ref);
        if ($ref === 'attached') {
            $file = self::attached();
            if (!$file) {
                throw new moodle_exception('noimageattached', 'local_fredkicommander');
            }
            return ['name' => $file->get_filename(), 'needs_credit' => false, 'credit' => ''];
        }
        $image = $SESSION->local_fredkicommander_images[$ref] ?? null;
        if (!$image) {
            throw new moodle_exception('imageunknown', 'local_fredkicommander', '', s($ref));
        }
        return ['name' => $image['title'] ?: $ref, 'needs_credit' => $image['needs_credit'],
            'credit' => self::credit($image)];
    }

    /**
     * Loads an image.
     *
     * @param string $ref "attached" or a reference from search()
     * @return array [filename, content, needs_credit, credit (HTML), title]
     */
    public static function load(string $ref): array {
        global $SESSION;
        $info = self::describe($ref);
        if (trim($ref) === 'attached') {
            $file = self::attached();
            $content = $file->get_content();
            $filename = $file->get_filename();
        } else {
            $image = $SESSION->local_fredkicommander_images[trim($ref)];
            $content = self::download($image['url']);
            $filename = self::filename($image['title'] ?: 'image', $content);
        }
        self::check_content($content);
        return ['filename' => $filename, 'content' => $content, 'needs_credit' => $info['needs_credit'],
            'credit' => $info['credit'], 'title' => $info['name']];
    }

    /**
     * Downloads an image of the search (through Moodle's curl with its security checks).
     *
     * @param string $url
     * @return string
     */
    protected static function download(string $url): string {
        global $CFG;
        if (self::$testresults !== null) {
            // Tests: a small PNG instead of a download.
            return self::test_png();
        }
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setopt(['CURLOPT_USERAGENT' => 'Moodle local_fredkicommander', 'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_MAXFILESIZE' => self::MAXBYTES]);
        $content = $curl->get($url);
        $info = $curl->get_info();
        if ($curl->get_errno() || (int)($info['http_code'] ?? 0) !== 200 || $content === '') {
            throw new moodle_exception('imagedownloadfailed', 'local_fredkicommander');
        }
        return (string)$content;
    }

    /**
     * Makes sure the content is a real image of an accepted type.
     *
     * @param string $content
     */
    protected static function check_content(string $content): void {
        if ($content === '' || strlen($content) > self::MAXBYTES) {
            throw new moodle_exception('imagetype', 'local_fredkicommander', '', implode(', ', self::EXTENSIONS));
        }
        $size = @getimagesizefromstring($content);
        $types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        if (!$size || !in_array($size[2], $types, true)) {
            throw new moodle_exception('imagetype', 'local_fredkicommander', '', implode(', ', self::EXTENSIONS));
        }
    }

    /**
     * A file name for a downloaded image.
     *
     * @param string $title
     * @param string $content
     * @return string
     */
    protected static function filename(string $title, string $content): string {
        $size = @getimagesizefromstring($content);
        $extension = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp'][$size[2] ?? 0] ?? 'jpg';
        $name = preg_replace('~[^A-Za-z0-9]+~', '-', \core_text::specialtoascii($title));
        $name = trim(\core_text::substr(strtolower((string)$name), 0, 50), '-');
        return ($name ?: 'image') . '.' . $extension;
    }

    /**
     * Credit line for an image of the search.
     *
     * @param array $image
     * @return string HTML
     */
    protected static function credit(array $image): string {
        $title = $image['source'] ? \html_writer::link($image['source'], s($image['title'] ?: '?')) : s($image['title']);
        $license = $image['licenseurl'] ? \html_writer::link($image['licenseurl'], s($image['license'])) : s($image['license']);
        return get_string('imagecredit', 'local_fredkicommander', (object)[
            'title' => $title,
            'creator' => s($image['creator'] ?: '?'),
            'license' => $license,
        ]);
    }

    /**
     * Copies files of an area into the area of the undo data (course context).
     *
     * @param int $contextid
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @return int item id of the copy (0 = there were no files)
     */
    public static function backup_area(int $contextid, string $component, string $filearea, int $itemid): int {
        $fs = get_file_storage();
        $files = $fs->get_area_files($contextid, $component, $filearea, $itemid, 'id', false);
        if (!$files) {
            return 0;
        }
        $backupid = (int)(microtime(true) * 1000) % 2000000000;
        foreach ($files as $file) {
            $fs->create_file_from_storedfile([
                'contextid' => $contextid,
                'component' => 'local_fredkicommander',
                'filearea' => 'undo',
                'itemid' => $backupid,
            ], $file);
        }
        return $backupid;
    }

    /**
     * Puts back files copied by backup_area().
     *
     * @param int $contextid
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @param int $backupid
     */
    public static function restore_area(int $contextid, string $component, string $filearea, int $itemid, int $backupid): void {
        $fs = get_file_storage();
        $fs->delete_area_files($contextid, $component, $filearea, $itemid);
        if (!$backupid) {
            return;
        }
        foreach ($fs->get_area_files($contextid, 'local_fredkicommander', 'undo', $backupid, 'id', false) as $file) {
            $fs->create_file_from_storedfile([
                'contextid' => $contextid,
                'component' => $component,
                'filearea' => $filearea,
                'itemid' => $itemid,
            ], $file);
        }
        $fs->delete_area_files($contextid, 'local_fredkicommander', 'undo', $backupid);
    }

    /**
     * A tiny PNG (for tests).
     *
     * @return string
     */
    public static function test_png(): string {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }
}
