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

namespace local_fredkicommander\tool;

use local_fredkicommander\activity_settings;
use moodle_exception;

/**
 * Write tool: changes the displayed size of images in the text of an activity (like the size fields of the
 * image dialogue in the Moodle editor). The image file itself stays as it is.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_image_size extends base {
    /** Text fields that may contain images. */
    const FIELDS = ['intro', 'content'];

    /** Style rules that are replaced by the new size and alignment. */
    const REPLACED = ['width', 'height', 'max-width', 'display', 'margin', 'margin-left', 'margin-right', 'float'];

    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Change the displayed size of images in a text and media area, page or activity description (like the ' .
            'size settings of the image dialogue in the Moodle editor; the proportions stay). width = pixels (e.g. ' .
            '"300") or percent of the width (e.g. "50%"). image = number of the image in the text (default: all). ' .
            'align = "left", "center" or "right" (optional). Use this when the user wants an image smaller, bigger or ' .
            'centred – never say that this is not possible.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id'],
            'width' => [PARAM_TEXT, true, 'pixels like "300" or percent like "50%"'],
            'image' => [PARAM_INT, false, 'number of the image in the text, 1 = first (default: all images)'],
            'align' => [PARAM_ALPHA, false, 'left, center or right'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     *
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:manageactivities');
    }

    /**
     * Checks the call and works out the new texts.
     *
     * @param array $args
     * @return array [cm, changes field => [old, new], number of images changed]
     */
    protected function prepare(array $args): array {
        [$cm, $instance] = activity_settings::load($args['cmid']);
        $this->get_course($cm->course);
        $width = self::parse_width($args['width']);
        $align = strtolower((string)($args['align'] ?? ''));
        if ($align !== '' && !in_array($align, ['left', 'center', 'right'], true)) {
            throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'align');
        }
        $changes = [];
        $count = 0;
        $number = 0;
        foreach (self::FIELDS as $field) {
            if (!isset($instance->$field) || stripos((string)$instance->$field, '<img') === false) {
                continue;
            }
            $old = (string)$instance->$field;
            $only = (int)($args['image'] ?? 0);
            $new = preg_replace_callback('~<img\b[^>]*>~i', function ($m) use ($only, $width, $align, &$number, &$count) {
                $number++;
                if ($only && $only !== $number) {
                    return $m[0];
                }
                $count++;
                return self::resize_tag($m[0], $width, $align);
            }, $old);
            if ($new !== $old) {
                $changes[$field] = [$old, $new];
            }
        }
        if (!$count) {
            throw new moodle_exception('noimages', 'local_fredkicommander', '', format_string($cm->name));
        }
        if (!$changes) {
            throw new moodle_exception('nochanges', 'local_fredkicommander');
        }
        return [$cm, $changes, $count];
    }

    /**
     * Checks a width.
     *
     * @param string $width
     * @return string "300px" or "50%"
     */
    public static function parse_width(string $width): string {
        $width = str_replace([' ', ','], ['', '.'], strtolower(trim($width)));
        if (preg_match('~^(\d{1,3}(\.\d+)?)%$~', $width, $m) && (float)$m[1] > 0 && (float)$m[1] <= 100) {
            return (strpos($m[1], '.') === false ? $m[1] : rtrim(rtrim($m[1], '0'), '.')) . '%';
        }
        if (preg_match('~^(\d{1,4})(px)?$~', $width, $m) && (int)$m[1] >= 10 && (int)$m[1] <= 4000) {
            return (int)$m[1] . 'px';
        }
        throw new moodle_exception('invalidarg', 'local_fredkicommander', '', 'width');
    }

    /**
     * Sets the size (and alignment) of one image tag; height follows the proportions.
     *
     * @param string $tag
     * @param string $width "300px" or "50%"
     * @param string $align "", left, center or right
     * @return string
     */
    public static function resize_tag(string $tag, string $width, string $align = ''): string {
        // Remove the old size: attributes and the matching parts of the style.
        $tag = preg_replace('~\s(width|height)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $tag);
        $style = '';
        if (preg_match('~\sstyle\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $tag, $m)) {
            $style = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
            $tag = str_replace($m[0], '', $tag);
        }
        $keep = [];
        foreach (explode(';', $style) as $rule) {
            $name = strtolower(trim(explode(':', $rule)[0]));
            if ($name === '' || in_array($name, self::REPLACED, true)) {
                continue;
            }
            $keep[] = trim($rule);
        }
        $keep[] = 'width: ' . $width;
        $keep[] = 'max-width: 100%';
        $keep[] = 'height: auto';
        if ($align === 'center') {
            $keep[] = 'display: block';
            $keep[] = 'margin-left: auto';
            $keep[] = 'margin-right: auto';
        } else if ($align === 'left' || $align === 'right') {
            $keep[] = 'float: ' . $align;
            $keep[] = $align === 'left' ? 'margin-right: 1em' : 'margin-left: 1em';
        }
        $attributes = ' style="' . s(implode('; ', $keep)) . ';"';
        if (substr($width, -2) === 'px') {
            $attributes = ' width="' . (int)$width . '"' . $attributes;
        }
        return preg_replace('~\s*/?>$~', $attributes . '>', $tag, 1);
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cm, , $count] = $this->prepare($args);
        return get_string('tool_set_image_size', 'local_fredkicommander', (object)[
            'activity' => format_string($cm->name), 'width' => self::parse_width($args['width']), 'count' => $count]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        [$cm, $changes, $count] = $this->prepare($args);
        $undo = ['cmid' => (int)$cm->id, 'texts' => []];
        foreach ($changes as $field => [$old, $new]) {
            activity_settings::write($cm, $field, $new);
            $undo['texts'][$field] = $old;
        }
        return [
            'result' => ['cmid' => (int)$cm->id, 'images' => $count],
            'summary' => get_string('done_set_image_size', 'local_fredkicommander', (object)[
                'activity' => format_string($cm->name), 'width' => self::parse_width($args['width']), 'count' => $count]),
            'undo' => $undo,
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        [$cm] = activity_settings::load($undo['cmid']);
        foreach ($undo['texts'] as $field => $old) {
            if (in_array($field, self::FIELDS, true)) {
                activity_settings::write($cm, $field, $old);
            }
        }
    }
}
