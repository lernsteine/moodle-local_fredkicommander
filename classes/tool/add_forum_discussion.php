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

/**
 * Write tool: starts a discussion (first post) in a forum.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_forum_discussion extends base {
    /**
     * Short English description of the tool for FredKI®.
     *
     * @return string
     */
    public function description(): string {
        return 'Start a discussion in a forum (cmid of a forum, e.g. the announcements forum from course_overview, or ' .
            '"$1.cmid" after add_activity type forum). "message" is plain text; paragraphs separated by empty lines, ' .
            'lists with "- ". "pinned" true keeps it at the top.';
    }

    /**
     * Parameters of the tool.
     *
     * @return array
     */
    public function params(): array {
        return [
            'cmid' => [PARAM_INT, true, 'course module id of the forum'],
            'subject' => [PARAM_TEXT, true, 'subject'],
            'message' => [PARAM_RAW, true, 'text of the first post'],
            'pinned' => [PARAM_BOOL, false, 'keep at the top'],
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
     * Loads the forum and checks the rights.
     *
     * @param int $cmid
     * @return array [cm, forum, context]
     */
    protected function load(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('forum', $cmid, 0, false, MUST_EXIST);
        $this->get_course($cm->course);
        $context = \context_module::instance($cm->id);
        require_capability('mod/forum:startdiscussion', $context);
        $forum = $DB->get_record('forum', ['id' => $cm->instance], '*', MUST_EXIST);
        return [$cm, $forum, $context];
    }

    /**
     * Readable description of what the call will do.
     *
     * @param array $args
     * @return string
     */
    public function preview(array $args): string {
        [$cm] = $this->load($args['cmid']);
        return get_string('tool_add_forum_discussion', 'local_fredkicommander', (object)[
            'forum' => format_string($cm->name), 'subject' => $args['subject']]);
    }

    /**
     * Runs the tool.
     *
     * @param array $args
     * @return array
     */
    public function run(array $args): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        require_once($CFG->libdir . '/filelib.php');
        [$cm, $forum, $context] = $this->load($args['cmid']);
        $message = str_replace(["\r\n", "\r"], "\n", strip_tags((string)$args['message']));
        $discussion = (object)[
            'course' => $cm->course,
            'forum' => $forum->id,
            'name' => $args['subject'],
            'subject' => $args['subject'],
            'message' => content_tool::html($message),
            'messageformat' => FORMAT_HTML,
            'messagetrust' => trusttext_trusted($context),
            'itemid' => file_get_unused_draft_itemid(),
            'groupid' => -1,
            'mailnow' => 0,
            'timestart' => 0,
            'timeend' => 0,
            'timelocked' => 0,
            'attachments' => null,
            'pinned' => !empty($args['pinned']) ? FORUM_DISCUSSION_PINNED : FORUM_DISCUSSION_UNPINNED,
        ];
        $id = forum_add_discussion($discussion);
        $event = \mod_forum\event\discussion_created::create([
            'context' => $context,
            'objectid' => $id,
            'other' => ['forumid' => $forum->id],
        ]);
        $event->trigger();
        return [
            'result' => ['discussionid' => (int)$id, 'cmid' => (int)$cm->id],
            'summary' => get_string('done_add_forum_discussion', 'local_fredkicommander', (object)[
                'forum' => format_string($cm->name), 'subject' => $args['subject']]),
            'undo' => ['cmid' => (int)$cm->id, 'discussionid' => (int)$id],
        ];
    }

    /**
     * Reverts a change made by run().
     *
     * @param array $undo
     */
    public function revert(array $undo): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        [$cm, $forum] = $this->load((int)$undo['cmid']);
        $discussion = $DB->get_record('forum_discussions', ['id' => $undo['discussionid'], 'forum' => $forum->id]);
        if ($discussion) {
            forum_delete_discussion($discussion, false, get_course($cm->course), $cm, $forum);
        }
    }
}
