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

use context;
use moodle_exception;

/**
 * Executes a confirmed plan step by step.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan {
    /** Placeholder pattern: $1.id */
    const PLACEHOLDER = '/^\$(\d+)\.([a-z_]+)$/';

    /**
     * Whether arguments contain references to earlier steps.
     *
     * @param array $args
     * @return bool
     */
    public static function has_placeholders(array $args): bool {
        foreach ($args as $value) {
            if (is_string($value) && preg_match(self::PLACEHOLDER, trim($value))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Replaces references with dummy values (only to validate the other arguments).
     *
     * @param array $args
     * @return array
     */
    public static function mask_placeholders(array $args): array {
        foreach ($args as $key => $value) {
            if (is_string($value) && preg_match(self::PLACEHOLDER, trim($value))) {
                $args[$key] = '1';
            }
        }
        return $args;
    }

    /**
     * Arguments as short readable text.
     *
     * @param array $args
     * @return string
     */
    public static function args_text(array $args): string {
        $parts = [];
        foreach ($args as $key => $value) {
            $parts[] = s($key) . ': ' . s(shorten_text(is_scalar($value) ? (string)$value : json_encode($value), 60));
        }
        return '(' . implode(', ', $parts) . ')';
    }

    /**
     * Runs all steps. Stops at the first error.
     *
     * @param context $chat
     * @param array $plan [['tool' => ..., 'args' => [...]], ...]
     * @param string $area '' for Moodle, 'fredki' for the FredKI® chat
     * @return array results per step
     */
    public static function execute(context $chat, array $plan, string $area = ''): array {
        global $DB;
        $done = [];
        $results = [];
        foreach (array_slice(array_values($plan), 0, agent::MAX_STEPS) as $i => $step) {
            $index = $i + 1;
            $name = (string)($step['tool'] ?? '');
            $args = is_array($step['args'] ?? null) ? $step['args'] : [];
            $item = ['index' => $index, 'tool' => $name, 'ok' => false, 'summary' => '', 'error' => '', 'logid' => 0,
                'revertible' => false, 'generate' => 0, 'cmid' => 0, 'focus' => '', 'quiz' => '', 'kind' => ''];
            $transaction = null;
            try {
                $args = self::resolve($args, $done);
                $tool = registry::get($chat, $name, $area);
                if (!$tool->is_write()) {
                    throw new moodle_exception('readonlyhere', 'local_fredkicommander', '', s($name));
                }
                $clean = $tool->clean_args($args);
                if ($tool->transactional($clean)) {
                    $transaction = $DB->start_delegated_transaction();
                }
                $out = $tool->run($clean);
                // A tool may keep secrets (e.g. an API key) out of the change log.
                $logsummary = (string)($out['logsummary'] ?? $out['summary']);
                $item['logid'] = logger::add($chat, $name, $clean, $logsummary, $out['undo'] ?? null);
                if ($transaction) {
                    $transaction->allow_commit();
                }
                $done[$index] = $out['result'] ?? [];
                $item['ok'] = true;
                $item['summary'] = (string)$out['summary'];
                $item['revertible'] = !empty($out['undo']);
                if (!empty($out['result']['generate'])) {
                    // Quiz questions that are written afterwards from the attached document.
                    $item['generate'] = (int)$out['result']['generate'];
                    $item['cmid'] = (int)$out['result']['cmid'];
                    $item['focus'] = (string)($out['result']['focus'] ?? '');
                    $item['quiz'] = (string)($out['result']['quiz'] ?? '');
                    $item['kind'] = (string)($out['result']['kind'] ?? 'questions');
                }
            } catch (\Throwable $e) {
                if ($transaction) {
                    try {
                        $transaction->rollback($e);
                    } catch (\Throwable $ignored) {
                        // Rollback re-throws the original exception.
                        unset($ignored);
                    }
                }
                $item['error'] = $e->getMessage();
                $item['logid'] = logger::add($chat, $name, $args, '', null, $e->getMessage());
                $results[] = $item;
                break; // Later steps may depend on this one.
            }
            $results[] = $item;
        }
        return $results;
    }

    /**
     * Replaces "$N.field" with values from earlier results.
     *
     * @param array $args
     * @param array $done results by step number
     * @return array
     */
    protected static function resolve(array $args, array $done): array {
        foreach ($args as $key => $value) {
            if (is_string($value) && preg_match(self::PLACEHOLDER, trim($value), $m)) {
                if (!isset($done[(int)$m[1]]) || !array_key_exists($m[2], $done[(int)$m[1]])) {
                    throw new moodle_exception('placeholdermissing', 'local_fredkicommander', '', s($value));
                }
                $args[$key] = $done[(int)$m[1]][$m[2]];
            }
        }
        return $args;
    }
}
