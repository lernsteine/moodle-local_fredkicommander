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

/**
 * Upgrade steps for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_fredkicommander_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120600) {
        // Chat history (Chronik).
        $table = new xmldb_table('local_fredkicommander_conv');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('contextid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('data', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('contextid', XMLDB_KEY_FOREIGN, ['contextid'], 'context', ['id']);
        $table->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120600, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026120602) {
        // The chat in courses is on by default; switch it on once for existing sites.
        set_config('coursechat', 1, 'local_fredkicommander');
        upgrade_plugin_savepoint(true, 2026120602, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026120801) {
        // Faster answers: models like Qwen 3 skip their long hidden reasoning.
        if (get_config('local_fredkicommander', 'nothink') === false) {
            set_config('nothink', 1, 'local_fredkicommander');
        }
        upgrade_plugin_savepoint(true, 2026120801, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026120900) {
        // Quiz questions are written in the background, without the time limit of the web server.
        $table = new xmldb_table('local_fredkicommander_job');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('contextid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('total', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('done', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('focus', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('document', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('logids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('error', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('contextid', XMLDB_KEY_FOREIGN, ['contextid'], 'context', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120900, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026121000) {
        // Background jobs also write glossary entries and book chapters.
        $table = new xmldb_table('local_fredkicommander_job');
        $field = new xmldb_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'questions', 'cmid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121000, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026121101) {
        // The open chat writes the batches of a job as well: the job keeps its place between the calls.
        $table = new xmldb_table('local_fredkicommander_job');
        $fields = [
            new xmldb_field('batchno', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0', 'error'),
            new xmldb_field('failures', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'batchno'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026121101, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026121200) {
        // Contents are no longer started as a separate PHP process (the open chat and the cron write them).
        unset_config('startnow', 'local_fredkicommander');
        upgrade_plugin_savepoint(true, 2026121200, 'local', 'fredkicommander');
    }

    if ($oldversion < 2026121609) {
        // Images are read by an agent in FredKI® only: the own address of an image model is gone (with its key).
        foreach (['visionendpoint', 'visionapikey', 'visionmodel'] as $name) {
            unset_config($name, 'local_fredkicommander');
        }
        upgrade_plugin_savepoint(true, 2026121609, 'local', 'fredkicommander');
    }

    return true;
}
