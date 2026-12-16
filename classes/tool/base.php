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

use context;
use context_course;
use context_system;
use moodle_exception;

/**
 * Base class of all FredKI® Commander tools.
 *
 * A tool is one clearly limited action FredKI may ask for. Read tools run
 * immediately (FredKI uses them to look things up). Write tools are only
 * collected into a plan, shown to the user and executed after confirmation.
 * Every tool checks the normal Moodle capabilities of the current user in
 * the target context, so FredKI can never do more than the user herself.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /** Parameter type for a JSON list or object (e.g. quiz questions). */
    const PARAM_JSON = 'fka_json';

    /** Tool is offered in the site chat. */
    const SCOPE_SYSTEM = 'system';
    /** Tool is offered in the course chat. */
    const SCOPE_COURSE = 'course';
    /** Tool is offered in the FredKI® chat (knowledge bases and agents of FredKI®). */
    const SCOPE_FREDKI = 'fredki';

    /** @var context Context of the chat (system or course). */
    protected context $chat;

    /** @var string Area of the chat: '' (Moodle) or 'fredki'. */
    protected string $area = '';

    /**
     * Constructor.
     *
     * @param context $chat context of the chat
     * @param string $area '' for Moodle, 'fredki' for the FredKI® chat (only in the system context)
     */
    public function __construct(context $chat, string $area = '') {
        $this->chat = $chat;
        $this->area = ($area === self::SCOPE_FREDKI && $chat->contextlevel == CONTEXT_SYSTEM) ? self::SCOPE_FREDKI : '';
    }

    /**
     * Tool name as used by FredKI, e.g. "set_setting".
     *
     * @return string
     */
    public function name(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /**
     * Short English description for FredKI.
     *
     * @return string
     */
    abstract public function description(): string;

    /**
     * Parameters: name => [PARAM_* type, required (bool), description].
     *
     * In a course chat the parameter "courseid" is always set to the current course.
     *
     * @return array
     */
    public function params(): array {
        return [];
    }

    /**
     * Whether the tool changes something (needs confirmation).
     *
     * @return bool
     */
    public function is_write(): bool {
        return true;
    }

    /**
     * Where the tool is offered.
     *
     * @return string[]
     */
    public function scopes(): array {
        return [self::SCOPE_SYSTEM, self::SCOPE_COURSE];
    }

    /**
     * Whether the current user may use this tool at all in this chat.
     * Used to build the tool list for FredKI. Detailed checks happen in run().
     *
     * @return bool
     */
    abstract public function available(): bool;

    /**
     * Human readable description of what the call will do (shown before confirmation).
     *
     * @param array $args cleaned arguments
     * @return string
     */
    abstract public function preview(array $args): string;

    /**
     * Run the tool.
     *
     * @param array $args cleaned arguments
     * @return array ['result' => array (returned to FredKI / later steps),
     *                'summary' => string, 'undo' => array|null]
     */
    abstract public function run(array $args): array;

    /**
     * Revert a change made by run().
     *
     * @param array $undo the undo data returned by run()
     */
    public function revert(array $undo): void {
        throw new moodle_exception('notrevertible', 'local_fredkicommander');
    }

    /**
     * Whether the chat is a course chat.
     *
     * @return bool
     */
    protected function in_course(): bool {
        return $this->chat->contextlevel == CONTEXT_COURSE;
    }

    /**
     * The scope of the chat.
     *
     * @return string
     */
    public function chat_scope(): string {
        if ($this->area === self::SCOPE_FREDKI) {
            return self::SCOPE_FREDKI;
        }
        return $this->in_course() ? self::SCOPE_COURSE : self::SCOPE_SYSTEM;
    }

    /**
     * Validates and cleans the arguments according to params().
     *
     * @param array $args raw arguments
     * @return array
     */
    public function clean_args(array $args): array {
        $clean = [];
        foreach ($this->params() as $name => [$type, $required, $desc]) {
            if ($name === 'courseid' && $this->in_course()) {
                $clean['courseid'] = (int)$this->chat->instanceid;
                continue;
            }
            if (!array_key_exists($name, $args) || $args[$name] === '' || $args[$name] === null) {
                if ($required) {
                    throw new moodle_exception('missingarg', 'local_fredkicommander', '', $name);
                }
                continue;
            }
            $value = $args[$name];
            if ($type === self::PARAM_JSON) {
                if (is_string($value)) {
                    $value = json_decode($value, true);
                }
                if (!is_array($value)) {
                    throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $name);
                }
                $clean[$name] = json_decode(json_encode($value), true);
                continue;
            }
            if (is_array($value) || is_object($value)) {
                throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $name);
            }
            if ($type === PARAM_BOOL) {
                $value = in_array(strtolower((string)$value), ['1', 'true', 'yes', 'on', 'ja'], true) ? 1 : 0;
            } else {
                $value = clean_param((string)$value, $type);
            }
            $clean[$name] = $value;
        }
        return $clean;
    }

    /**
     * Description of the tool for FredKI.
     *
     * @return array
     */
    public function export_for_agent(): array {
        $params = [];
        foreach ($this->params() as $name => [$type, $required, $desc]) {
            if ($name === 'courseid' && $this->in_course()) {
                continue; // Always the current course.
            }
            $params[$name] = ($required ? 'required' : 'optional') . ', ' . $this->type_label($type) . ': ' . $desc;
        }
        return [
            'tool' => $this->name(),
            'kind' => $this->is_write() ? 'write' : 'read',
            'description' => $this->description(),
            'args' => (object)$params,
        ];
    }

    /**
     * Friendly name of a PARAM_* type.
     *
     * @param string $type
     * @return string
     */
    protected function type_label(string $type): string {
        switch ($type) {
            case PARAM_INT:
                return 'integer';
            case PARAM_BOOL:
                return 'boolean';
            case PARAM_URL:
                return 'url';
            case self::PARAM_JSON:
                return 'JSON list';
            case PARAM_RAW:
            case PARAM_CLEANHTML:
                return 'text/html';
            default:
                return 'text';
        }
    }

    /**
     * Loads the target course and checks that it belongs to the chat.
     *
     * @param int $courseid
     * @return \stdClass
     */
    protected function get_course(int $courseid): \stdClass {
        if ($this->in_course() && $courseid != $this->chat->instanceid) {
            throw new moodle_exception('wrongcourse', 'local_fredkicommander');
        }
        if ($courseid == SITEID) {
            throw new moodle_exception('wrongcourse', 'local_fredkicommander');
        }
        return get_course($courseid);
    }

    /**
     * Context of a course.
     *
     * @param int $courseid
     * @return context_course
     */
    protected function course_context(int $courseid): context_course {
        $this->get_course($courseid);
        return context_course::instance($courseid);
    }

    /**
     * Whether the user has a capability in the system context and the chat is the site chat.
     *
     * @param string $capability
     * @return bool
     */
    protected function site_cap(string $capability): bool {
        return !$this->in_course() && has_capability($capability, context_system::instance());
    }

    /**
     * Whether the user has a capability in the chat context (course) or anywhere (site chat).
     * For the site chat we only check the system context; the real check happens in run().
     *
     * @param string $capability
     * @return bool
     */
    protected function chat_cap(string $capability): bool {
        if ($this->in_course()) {
            return has_capability($capability, $this->chat);
        }
        return has_capability($capability, context_system::instance());
    }

    /**
     * Converts a date "YYYY-MM-DD" (or "YYYY-MM-DD HH:MM") in the user's time zone into a timestamp.
     *
     * @param string $date
     * @return int
     */
    protected function parse_date(string $date): int {
        $tz = \core_date::get_user_timezone_object();
        foreach (['Y-m-d H:i', 'Y-m-d', 'd.m.Y H:i', 'd.m.Y'] as $format) {
            $dt = \DateTime::createFromFormat('!' . $format, trim($date), $tz);
            if ($dt !== false) {
                return $dt->getTimestamp();
            }
        }
        throw new moodle_exception('invaliddate', 'local_fredkicommander', '', $date);
    }

    /**
     * Whether the tool runs inside a database transaction. Tools that use Moodle's backup and restore
     * (duplicate, recycle bin) manage their own transactions and return false.
     *
     * @param array $args cleaned arguments
     * @return bool
     */
    public function transactional(array $args): bool {
        return true;
    }

    /**
     * Moves a course module within its course: to the top or the end of a section, or before another module.
     *
     * @param \stdClass $course
     * @param int $cmid module to move
     * @param int $sectionnum target section number
     * @param string $position "top" or "bottom" (used when $beforecmid is 0)
     * @param int $beforecmid module to put it before (0 = use $position)
     */
    protected function place_module(
        \stdClass $course,
        int $cmid,
        int $sectionnum,
        string $position = 'bottom',
        int $beforecmid = 0
    ): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $sectionnum]);
        if (!$section) {
            throw new moodle_exception('sectionnotfound', 'local_fredkicommander', '', $sectionnum);
        }
        $cm = get_coursemodule_from_id('', $cmid, $course->id, false, MUST_EXIST);
        $before = null;
        if ($beforecmid && $beforecmid != $cmid) {
            $other = get_coursemodule_from_id('', $beforecmid, $course->id, false, IGNORE_MISSING);
            if ($other && (int)$other->section === (int)$section->id) {
                $before = $other;
            }
        } else if ($position === 'top') {
            foreach (array_filter(explode(',', (string)$section->sequence)) as $id) {
                if ((int)$id !== (int)$cm->id) {
                    $before = (object)['id' => (int)$id];
                }
                break;
            }
        }
        if (!$before && (int)$cm->section === (int)$section->id) {
            $sequence = array_values(array_filter(explode(',', (string)$section->sequence)));
            if ($position !== 'top' && end($sequence) == $cm->id) {
                return; // Already at the end.
            }
            if ($position === 'top' && reset($sequence) == $cm->id) {
                return; // Already at the top.
            }
        }
        moveto_module($cm, $section, $before);
    }

    /**
     * Where a course module is now: its section number and the module after it (0 = it is the last one).
     *
     * @param int $cmid
     * @return array ['section' => int, 'beforecmid' => int]
     */
    protected function module_position(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        $section = $DB->get_record('course_sections', ['id' => $cm->section], '*', MUST_EXIST);
        $sequence = array_values(array_filter(explode(',', (string)$section->sequence)));
        $index = array_search((string)$cm->id, $sequence, true);
        $next = ($index !== false && isset($sequence[$index + 1])) ? (int)$sequence[$index + 1] : 0;
        return ['section' => (int)$section->section, 'beforecmid' => $next];
    }

    /**
     * Shortens text for previews.
     *
     * @param string|null $text
     * @param int $length
     * @return string
     */
    protected function short(?string $text, int $length = 80): string {
        return shorten_text(trim(strip_tags((string)$text)), $length);
    }
}
