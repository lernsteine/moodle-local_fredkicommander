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
 * Contents written from a document a few at a time, so that no web server time limit stops them. The open chat
 * writes one batch after the other; the background task (cron, or started at once) does the same when the chat is
 * closed.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_job {
    /** Seconds the AI model may take for one batch in the background. */
    const TIMEOUT = 600;
    /** Failed batches in a row before the job stops. */
    const MAXFAILURES = 3;
    /** Finished jobs are deleted after this many seconds. */
    const KEEP = 7 * DAYSECS;

    /**
     * Creates a job and queues the background task.
     *
     * @param \context $chat
     * @param int $cmid quiz
     * @param int $total questions to write
     * @param string $focus topic
     * @param string $document text of the document
     * @param string $kind questions, glossary or book
     * @return \stdClass job record
     */
    public static function start(
        \context $chat,
        int $cmid,
        int $total,
        string $focus,
        string $document,
        string $kind = 'questions'
    ): \stdClass {
        global $DB, $USER;
        $settings = content_writer::kind($kind);
        registry::get($chat, $settings['tool']); // Checks that the user may add such contents here.
        $cm = get_coursemodule_from_id($settings['modname'], $cmid, 0, false, MUST_EXIST);
        if ($chat->contextlevel == CONTEXT_COURSE && (int)$cm->course !== (int)$chat->instanceid) {
            throw new \moodle_exception('invalidarg', 'local_fredkicommander', '', 'cmid');
        }
        [$document] = document::limit(trim(clean_param($document, PARAM_NOTAGS)));
        $now = time();
        $job = (object)[
            'userid' => $USER->id,
            'contextid' => $chat->id,
            'cmid' => $cm->id,
            'kind' => $kind,
            'total' => max(1, min(tool\add_quiz_questions::MAXQUESTIONS, $total)),
            'done' => 0,
            'status' => 'queued',
            'focus' => \core_text::substr(trim($focus), 0, 255),
            'document' => $document,
            'logids' => '[]',
            'error' => '',
            'batchno' => 0,
            'failures' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $job->id = $DB->insert_record('local_fredkicommander_job', $job);
        $task = new task\write_questions();
        $task->set_custom_data(['jobid' => (int)$job->id]);
        $task->set_userid($USER->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        if ($taskid && get_config('local_fredkicommander', 'startnow') !== '0') {
            self::spawn((int)$taskid);
        }
        return $job;
    }

    /**
     * Starts the background task at once as a separate PHP process on the server, without waiting for the cron.
     * It does not depend on the browser or the time limit of the web server. If PHP cannot be started this way
     * (no path to PHP in the system paths, or exec() switched off), the cron takes over as usual.
     *
     * @param int $taskid id of the ad-hoc task
     * @return bool whether the process was started
     */
    public static function spawn(int $taskid): bool {
        global $CFG;
        $php = trim((string)($CFG->pathtophp ?? ''));
        if (PHPUNIT_TEST || $php === '' || !is_executable($php) || !function_exists('exec') || DIRECTORY_SEPARATOR !== '/') {
            return false;
        }
        $script = $CFG->dirroot . '/admin/cli/adhoc_task.php';
        $command = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg('--id=' . $taskid) .
            ' --force > /dev/null 2>&1 &';
        $output = [];
        $status = 1;
        @exec($command, $output, $status);
        return $status === 0;
    }

    /**
     * A job of the current user.
     *
     * @param int $jobid
     * @return \stdClass
     */
    public static function get(int $jobid): \stdClass {
        global $DB, $USER;
        return $DB->get_record('local_fredkicommander_job', ['id' => $jobid, 'userid' => $USER->id], '*', MUST_EXIST);
    }

    /**
     * Asks a running job to stop after the current batch.
     *
     * @param int $jobid
     */
    public static function stop(int $jobid): void {
        global $DB;
        $job = self::get($jobid);
        if (in_array($job->status, ['queued', 'running'], true)) {
            $DB->set_field(
                'local_fredkicommander_job',
                'status',
                $job->status === 'queued' ? 'stopped' : 'stopping',
                ['id' => $job->id]
            );
        }
    }

    /**
     * Writes all contents of a job (called by the background task as the user who asked). While the chat is open it
     * writes batches as well; a lock makes sure that only one of them works on a job at a time.
     *
     * @param int $jobid
     */
    public static function run(int $jobid): void {
        global $DB;
        while (true) {
            $status = $DB->get_field('local_fredkicommander_job', 'status', ['id' => $jobid]);
            if (!in_array($status, ['queued', 'running', 'stopping'], true)) {
                return;
            }
            if (!self::step($jobid, self::TIMEOUT)) {
                sleep(5); // The chat is writing a batch right now.
            }
        }
    }

    /**
     * Writes one batch of a job. Called by the open chat (every few seconds) and by the background task.
     *
     * @param int $jobid
     * @param int $timeout seconds the AI model may take
     * @return bool false if someone else is working on the job right now
     */
    public static function step(int $jobid, int $timeout): bool {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_fredkicommander')->get_lock('job' . $jobid, 0, 2 * $timeout);
        if (!$lock) {
            return false;
        }
        try {
            $DB->delete_records_select(
                'local_fredkicommander_job',
                'timemodified < :old AND status IN (:a, :b, :c)',
                ['old' => time() - self::KEEP, 'a' => 'done', 'b' => 'stopped', 'c' => 'failed']
            );
            $job = $DB->get_record('local_fredkicommander_job', ['id' => $jobid]);
            if ($job) {
                self::write_next($job, $timeout);
            }
        } finally {
            $lock->release();
        }
        return true;
    }

    /**
     * Writes the next batch of a job and saves the progress.
     *
     * @param \stdClass $job
     * @param int $timeout
     */
    protected static function write_next(\stdClass $job, int $timeout): void {
        if ($job->status === 'stopping') {
            self::update($job, ['status' => 'stopped']);
            return;
        }
        if (!in_array($job->status, ['queued', 'running'], true)) {
            return;
        }
        if ($job->done >= $job->total) {
            self::update($job, ['status' => 'done', 'error' => '', 'document' => '']);
            return;
        }
        if ($job->status === 'queued') {
            self::update($job, ['status' => 'running']);
        }
        $chat = \context::instance_by_id($job->contextid);
        $agent = new agent($chat);
        $agent->set_timeout($timeout);
        $settings = content_writer::kind((string)($job->kind ?: 'questions'));
        $batches = (int)ceil($job->total / $settings['batch']);
        $size = max(1, intdiv($settings['batch'], 2 ** min(4, (int)$job->failures))); // Smaller batches answer faster.
        $count = min($size, $job->total - $job->done);
        try {
            $result = self::write_batch($chat, $agent, $job, $count, (int)$job->batchno, $batches);
        } catch (\Throwable $e) {
            $result = ['added' => 0, 'logid' => 0, 'error' => $e->getMessage()];
        }
        if ($result['added'] > 0) {
            $logids = json_decode((string)$job->logids, true) ?: [];
            $logids[] = $result['logid'];
            $done = $job->done + $result['added'];
            $changes = ['done' => $done, 'logids' => json_encode($logids), 'error' => '', 'failures' => 0,
                'batchno' => $job->batchno + 1];
            if ($done >= $job->total) {
                $changes += ['status' => 'done', 'document' => ''];
            }
            self::update($job, $changes);
            return;
        }
        $failures = $job->failures + 1;
        $changes = ['error' => $result['error'], 'failures' => $failures, 'batchno' => $job->batchno + 1];
        if ($failures >= self::MAXFAILURES) {
            $changes['status'] = 'failed';
        }
        self::update($job, $changes);
    }

    /**
     * Writes one batch of questions and adds them to the quiz.
     *
     * @param \context $chat
     * @param agent $agent
     * @param \stdClass $job
     * @param int $count
     * @param int $batch
     * @param int $batches
     * @return array ['added' => int, 'logid' => int, 'error' => string]
     */
    public static function write_batch(
        \context $chat,
        agent $agent,
        \stdClass $job,
        int $count,
        int $batch,
        int $batches
    ): array {
        global $DB;
        $kind = (string)($job->kind ?: 'questions');
        $settings = content_writer::kind($kind);
        $cm = get_coursemodule_from_id($settings['modname'], $job->cmid, 0, false, MUST_EXIST);
        $focus = trim((string)$job->focus);
        $excerpt = '';
        if (trim((string)$job->document) !== '') {
            $words = preg_split('/[^\p{L}\p{N}_]+/u', \core_text::strtolower($focus), -1, PREG_SPLIT_NO_EMPTY);
            $words = array_values(array_filter($words, fn($w) => \core_text::strlen($w) >= 4));
            $excerpt = document::slice((string)$job->document, $words, $settings['budget'], $batch, $batches);
        }
        $existing = content_writer::existing($kind, (int)$cm->instance);
        $prompt = content_writer::prompt($kind, $excerpt, $focus, format_string($cm->name), $count, $existing, (int)$cm->id);
        $raw = $agent->complete($prompt);
        $items = content_writer::parse($kind, $raw);
        if ($items === null) {
            $again = $prompt . "\n\nYour last answer contained nothing usable. Write it now, in \"plan\" as shown. " .
                'Do not ask the user.';
            $raw = $agent->complete($again);
            $items = content_writer::parse($kind, $raw);
        }
        if (trim(strip_tags(preg_replace('~<think>.*?</think>~s', '', $raw))) === '') {
            // The AI model answered with nothing at all: almost always a problem of the AI server.
            return ['added' => 0, 'logid' => 0, 'error' => get_string('contentempty', 'local_fredkicommander')];
        }
        $hint = ' – ' . shorten_text(trim(strip_tags($raw)), 300);
        if (!$items) {
            return ['added' => 0, 'logid' => 0, 'error' => get_string('questionsunreadable', 'local_fredkicommander') . $hint];
        }
        $args = ['cmid' => $cm->id, $settings['key'] => array_slice($items, 0, $count)];
        $steps = plan::execute($chat, [['tool' => $settings['tool'], 'args' => $args]]);
        $step = reset($steps);
        if (!$step['ok']) {
            return ['added' => 0, 'logid' => 0, 'error' => $step['error'] . $hint];
        }
        $undo = json_decode((string)$DB->get_field('local_fredkicommander_log', 'undodata', ['id' => $step['logid']]), true);
        $added = count($undo['questionids'] ?? $undo['ids'] ?? []);
        return ['added' => $added, 'logid' => (int)$step['logid'], 'error' => ''];
    }

    /**
     * Status of a job for the chat.
     *
     * @param \stdClass $job
     * @return array
     */
    public static function status(\stdClass $job): array {
        $error = (string)$job->error;
        if ($error !== '' && !has_capability('local/fredkicommander:viewlog', \context_system::instance())) {
            // Only administrators see the answer of the model behind an error.
            $error = preg_replace('~ – .*$~su', '', $error);
        }
        return [
            'jobid' => (int)$job->id,
            'status' => (string)$job->status,
            'done' => (int)$job->done,
            'total' => (int)$job->total,
            'error' => $error,
            'logids' => array_map('intval', json_decode((string)$job->logids, true) ?: []),
            'waiting' => $job->status === 'queued' ? time() - (int)$job->timecreated : 0,
            'kind' => (string)($job->kind ?: 'questions'),
        ];
    }

    /**
     * Saves changes of a job.
     *
     * @param \stdClass $job
     * @param array $changes
     */
    protected static function update(\stdClass $job, array $changes): void {
        global $DB;
        foreach ($changes as $field => $value) {
            $job->$field = $value;
        }
        $changes['id'] = $job->id;
        $changes['timemodified'] = time();
        $DB->update_record('local_fredkicommander_job', (object)$changes);
    }
}
