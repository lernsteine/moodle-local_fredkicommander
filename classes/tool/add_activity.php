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

use moodle_exception;

/**
 * Write tool: add simple content to a course (text and media area, page, link).
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_activity extends base {
    /** Supported module types. */
    const TYPES = ['label', 'page', 'url', 'forum', 'assign'];

    /**
     * Short English description of the tool for FredKI®.
     * @return string
     */
    public function description(): string {
        return 'Add an activity or resource to a course section. type "label" = text and media area on the course page ' .
            '(content = HTML), "page" = page with HTML content, "url" = link (url required), "forum", "assign" ' .
            '(duedate optional). Other types with Moodle defaults: ' . implode(', ', self::generic_types()) . '. ' .
            'content = description. position "top" puts it at the top of the section (default: at the end). ' .
            'Never put placeholders (example URLs, "insert image here") into content. ' .
            'The result contains the course module id ("$N.cmid").';
    }

    /**
     * Parameters of the tool.
     * @return array
     */
    public function params(): array {
        return [
            'courseid' => [PARAM_INT, true, 'course id'],
            'section' => [PARAM_INT, false, 'section number (default 1)'],
            'type' => [PARAM_PLUGIN, true, 'module name, e.g. forum, glossary, quiz, wiki'],
            'name' => [PARAM_TEXT, false, 'name; default = name of the activity type'],
            'content' => [PARAM_CLEANHTML, false, 'HTML content (label, page) or description (url)'],
            'url' => [PARAM_URL, false, 'web address for type url'],
            'visible' => [PARAM_BOOL, false, '1 = visible (default), 0 = hidden'],
            'duedate' => [PARAM_TEXT, false, 'due date for assign, YYYY-MM-DD or YYYY-MM-DD HH:MM'],
            'position' => [PARAM_ALPHA, false, '"top" = first item of the section, "bottom" = last (default)'],
        ];
    }

    /**
     * Whether the current user may use this tool in this chat.
     * @return bool
     */
    public function available(): bool {
        return $this->chat_cap('moodle/course:manageactivities');
    }

    /** Modules that need files or external packages and cannot be created empty. */
    const EXCLUDED = ['resource', 'scorm', 'imscp', 'h5pactivity', 'lti', 'qbank', 'subsection'];

    /**
     * Further activity types that can be created with Moodle's own defaults (module generators).
     *
     * @return string[]
     */
    public static function generic_types(): array {
        global $CFG, $DB;
        $types = [];
        foreach ($DB->get_fieldset_select('modules', 'name', 'visible = 1') as $name) {
            if (in_array($name, self::TYPES, true) || in_array($name, self::EXCLUDED, true)) {
                continue;
            }
            if (file_exists($CFG->dirroot . '/mod/' . $name . '/tests/generator/lib.php')) {
                $types[] = $name;
            }
        }
        sort($types);
        return $types;
    }

    /**
     * Checks arguments and rights.
     *
     * @param array $args
     * @return \stdClass course
     */
    protected function check(array $args): \stdClass {
        global $DB;
        $course = $this->get_course($args['courseid']);
        $context = \context_course::instance($course->id);
        if (!in_array($args['type'], self::TYPES, true) && !in_array($args['type'], self::generic_types(), true)) {
            throw new moodle_exception('typenotsupported', 'local_fredkicommander', '', $args['type']);
        }
        if (!$DB->record_exists('modules', ['name' => $args['type'], 'visible' => 1])) {
            throw new moodle_exception('pluginnotfound', 'local_fredkicommander', '', 'mod_' . $args['type']);
        }
        require_capability('moodle/course:manageactivities', $context);
        require_capability('mod/' . $args['type'] . ':addinstance', $context);
        if ($args['type'] === 'url' && empty($args['url'])) {
            throw new moodle_exception('missingarg', 'local_fredkicommander', '', 'url');
        }
        if (!$DB->record_exists('course_sections', ['course' => $course->id, 'section' => $args['section']])) {
            throw new moodle_exception('sectionnotfound', 'local_fredkicommander', '', $args['section']);
        }
        return $course;
    }

    /**
     * Fills in the section if the user did not name one: section 1, or the general section if there is none.
     *
     * @param array $args
     * @return array
     */
    protected function defaults(array $args): array {
        global $DB;
        if (!isset($args['section'])) {
            $courseid = (int)($args['courseid'] ?? 0);
            $args['section'] = $DB->record_exists('course_sections', ['course' => $courseid, 'section' => 1]) ? 1 : 0;
        }
        return $args;
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        $args = $this->defaults($args);
        $course = $this->check($args);
        return get_string('tool_add_activity', 'local_fredkicommander', (object)[
            'type' => get_string('modulename', 'mod_' . $args['type']),
            'name' => $args['name'] ?? $this->short($args['content'] ?? '', 50),
            'course' => format_string($course->fullname),
            'section' => get_section_name($course, $args['section']),
        ]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        $args = $this->defaults($args);
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');
        require_once($CFG->libdir . '/filelib.php');
        $course = $this->check($args);
        $content = $args['content'] ?? '';
        if (!in_array($args['type'], self::TYPES, true)) {
            return $this->run_generic($course, $args);
        }
        $info = (object)[
            'modulename' => $args['type'],
            'course' => $course->id,
            'section' => $args['section'],
            'visible' => $args['visible'] ?? 1,
            'name' => $args['name'] ?? ($args['type'] === 'label' ? '' : get_string('modulename', 'mod_' . $args['type'])),
            'cmidnumber' => '',
            'introeditor' => ['text' => $args['type'] === 'page' ? '' : $content, 'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid()],
        ];
        if ($args['type'] === 'page') {
            $info->content = $content;
            $info->contentformat = FORMAT_HTML;
            $info->display = RESOURCELIB_DISPLAY_OPEN;
            $info->printintro = 0;
            $info->printheading = 1;
            $info->printlastmodified = 1;
        } else if ($args['type'] === 'url') {
            $info->externalurl = $args['url'];
            $info->display = RESOURCELIB_DISPLAY_AUTO;
            $info->printintro = 1;
        } else if ($args['type'] === 'forum') {
            $info->type = 'general';
            $info->forcesubscribe = 0;
            $info->trackingtype = 1;
            $info->maxbytes = 0;
            $info->maxattachments = 9;
            $info->displaywordcount = 0;
            $info->rsstype = 0;
            $info->rssarticles = 0;
            $info->assessed = 0;
            $info->scale = 0;
            $info->grade_forum = 0;
            $info->blockafter = 0;
            $info->blockperiod = 0;
            $info->warnafter = 0;
            $info->duedate = 0;
            $info->cutoffdate = 0;
            $info->lockdiscussionafter = 0;
        } else if ($args['type'] === 'assign') {
            $info->alwaysshowdescription = 1;
            $info->submissiondrafts = 0;
            $info->requiresubmissionstatement = 0;
            $info->sendnotifications = 0;
            $info->sendlatenotifications = 0;
            $info->sendstudentnotifications = 1;
            $info->duedate = empty($args['duedate']) ? 0 : $this->parse_date($args['duedate']);
            $info->cutoffdate = 0;
            $info->gradingduedate = 0;
            $info->allowsubmissionsfromdate = 0;
            $info->grade = 100;
            $info->teamsubmission = 0;
            $info->requireallteammemberssubmit = 0;
            $info->teamsubmissiongroupingid = 0;
            $info->blindmarking = 0;
            $info->hidegrader = 0;
            $info->attemptreopenmethod = 'untilpass';
            $info->maxattempts = 1;
            $info->markingworkflow = 0;
            $info->markingallocation = 0;
            $info->markinganonymous = 0;
            $info->preventsubmissionnotingroup = 0;
            $info->activity = '';
            $info->activityformat = FORMAT_HTML;
            $info->timelimit = 0;
            $info->submissionattachments = 0;
            $info->assignsubmission_onlinetext_enabled = 1;
            $info->assignsubmission_onlinetext_wordlimit = 0;
            $info->assignsubmission_file_enabled = 1;
            $info->assignsubmission_file_maxfiles = 1;
            $info->assignsubmission_file_maxsizebytes = 0;
            $info->assignsubmission_file_filetypes = '';
            $info->assignfeedback_comments_enabled = 1;
        }
        $result = create_module($info);
        $this->position($course, (int)$result->coursemodule, $args);
        return [
            'result' => ['cmid' => (int)$result->coursemodule, 'courseid' => (int)$course->id],
            'summary' => get_string('done_add_activity', 'local_fredkicommander', (object)[
                'type' => get_string('modulename', 'mod_' . $args['type']),
                'name' => $args['name'] ?? '', 'course' => format_string($course->fullname)]),
            'undo' => ['cmid' => (int)$result->coursemodule],
        ];
    }

    /**
     * Puts a new module at the top of its section if asked for.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param array $args
     */
    protected function position(\stdClass $course, int $cmid, array $args): void {
        if (($args['position'] ?? '') === 'top') {
            $this->place_module($course, $cmid, (int)$args['section'], 'top');
        }
    }

    /**
     * Creates an activity with the defaults of its module generator.
     *
     * @param \stdClass $course
     * @param array $args
     * @return array
     */
    protected function run_generic(\stdClass $course, array $args): array {
        global $CFG;
        require_once($CFG->libdir . '/testing/generator/lib.php');
        $generator = (new \testing_data_generator())->get_plugin_generator('mod_' . $args['type']);
        $record = [
            'course' => $course->id,
            'name' => $args['name'] ?? get_string('modulename', 'mod_' . $args['type']),
            'intro' => $args['content'] ?? '',
            'introformat' => FORMAT_HTML,
            'visible' => $args['visible'] ?? 1,
        ];
        $instance = $generator->create_instance($record, ['section' => $args['section']]);
        $this->position($course, (int)$instance->cmid, $args);
        return [
            'result' => ['cmid' => (int)$instance->cmid, 'courseid' => (int)$course->id],
            'summary' => get_string('done_add_activity', 'local_fredkicommander', (object)[
                'type' => get_string('modulename', 'mod_' . $args['type']),
                'name' => $record['name'], 'course' => format_string($course->fullname)]),
            'undo' => ['cmid' => (int)$instance->cmid],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $cm = get_coursemodule_from_id('', $undo['cmid'], 0, false, MUST_EXIST);
        require_capability('moodle/course:manageactivities', \context_module::instance($cm->id));
        course_delete_module($cm->id);
    }
}
