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
 * Shared helpers for reading and changing the settings of an activity.
 *
 * The settings are the columns of the activity's own table (e.g. glossary,
 * forum, quiz) plus the group mode of the course module.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_settings {
    /** Columns that are never offered or changed. */
    const EXCLUDED = ['id', 'course', 'name', 'timecreated', 'timemodified', 'introformat', 'revision',
        'password', 'secret', 'token', 'apikey', 'cmid', 'coursemodule'];

    /** Settings of the course module itself. */
    const CM_FIELDS = ['groupmode', 'idnumber'];

    /**
     * Loads the course module and checks the capability to edit it.
     *
     * @param int $cmid
     * @return array [cm, instance record, module context]
     */
    public static function load(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        require_capability('moodle/course:manageactivities', $context);
        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance], '*', MUST_EXIST);
        return [$cm, $instance, $context];
    }

    /**
     * Column definitions of the activity table that may be changed.
     *
     * @param string $modname
     * @return \database_column_info[] name => column
     */
    public static function columns(string $modname): array {
        global $DB;
        $columns = [];
        foreach ($DB->get_columns($modname) as $name => $column) {
            if (in_array($name, self::EXCLUDED, true)) {
                continue;
            }
            foreach (['password', 'secret', 'token', 'key'] as $sensitive) {
                if (strpos($name, $sensitive) !== false) {
                    continue 2;
                }
            }
            $columns[$name] = $column;
        }
        return $columns;
    }

    /**
     * Human readable label of a setting, if the activity plugin has one.
     *
     * @param string $modname
     * @param string $field
     * @return string|null
     */
    public static function label(string $modname, string $field): ?string {
        $sm = get_string_manager();
        foreach (['mod_' . $modname, 'moodle', 'grades', 'completion'] as $component) {
            if ($sm->string_exists($field, $component)) {
                return strip_tags(get_string($field, $component));
            }
        }
        return null;
    }

    /**
     * Allowed values of a text setting with a fixed list of choices (e.g. the display format of a glossary).
     *
     * @param string $modname
     * @param string $field
     * @param string|null $current current value (helps to recognise a list of choices)
     * @return array value => label (empty if the setting has no fixed list)
     */
    public static function choices(string $modname, string $field, ?string $current = null): array {
        global $CFG;
        $choices = [];
        if ($modname === 'glossary' && $field === 'displayformat') {
            require_once($CFG->dirroot . '/mod/glossary/lib.php');
            foreach (glossary_get_available_formats() as $format) {
                if (empty($format->visible)) {
                    continue;
                }
                $key = 'displayformat' . $format->name;
                $choices[$format->name] = get_string_manager()->string_exists($key, 'mod_glossary')
                    ? get_string($key, 'mod_glossary') : $format->name;
            }
            return $choices;
        }
        if ($modname === 'forum' && $field === 'type') {
            foreach (['general', 'eachuser', 'single', 'qanda', 'blog'] as $type) {
                $choices[$type] = get_string($type . 'forum', 'mod_forum');
            }
            return $choices;
        }
        // Generic: language strings "<field><value>" of the plugin, if the current value is one of them.
        if ($current === null || $current === '' || !preg_match('/^[a-z0-9]+$/', $current)) {
            return [];
        }
        $strings = get_string_manager()->load_component_strings('mod_' . $modname, current_language());
        if (!isset($strings[$field . $current])) {
            return [];
        }
        foreach ($strings as $key => $label) {
            if (strpos($key, $field) !== 0) {
                continue;
            }
            $value = substr($key, strlen($field));
            $noise = in_array($value, ['help', 'desc', 'setup', 'link', 'default'], true);
            if (!$noise && preg_match('/^[a-z0-9]{2,}$/', $value)) {
                $choices[$value] = strip_tags($label);
            }
        }
        return $choices;
    }

    /**
     * Finds the value of a choice from a value or a label (e.g. "Vollständig mit Autor" -> "fullwithauthor").
     *
     * @param array $choices value => label
     * @param string $value
     * @return string|null
     */
    public static function match_choice(array $choices, string $value): ?string {
        $value = trim($value);
        if (array_key_exists($value, $choices)) {
            return (string)$value;
        }
        $needle = \core_text::strtolower($value);
        foreach ($choices as $key => $label) {
            if (\core_text::strtolower(trim($label)) === $needle || strtolower((string)$key) === $needle) {
                return (string)$key;
            }
        }
        foreach ($choices as $key => $label) {
            if ($needle !== '' && strpos(\core_text::strtolower($label), $needle) !== false) {
                return (string)$key;
            }
        }
        return null;
    }

    /**
     * Cleans a new value according to the column type.
     *
     * @param \database_column_info $column
     * @param string $value
     * @return int|float|string
     */
    public static function clean(\database_column_info $column, string $value) {
        $value = trim($value);
        switch ($column->meta_type) {
            case 'I':
            case 'R':
                $lower = strtolower($value);
                if (in_array($lower, ['true', 'yes', 'on', 'ja'], true)) {
                    return 1;
                }
                if (in_array($lower, ['false', 'no', 'off', 'nein'], true)) {
                    return 0;
                }
                if (!preg_match('/^-?\d+$/', $value)) {
                    throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $column->name);
                }
                return (int)$value;
            case 'N':
            case 'F':
                if (!is_numeric(str_replace(',', '.', $value))) {
                    throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $column->name);
                }
                return (float)str_replace(',', '.', $value);
            case 'X':
                return clean_text($value, FORMAT_HTML);
            default:
                $value = clean_param($value, PARAM_TEXT);
                if ($column->max_length > 0 && \core_text::strlen($value) > $column->max_length) {
                    throw new moodle_exception('invalidarg', 'local_fredkicommander', '', $column->name);
                }
                return $value;
        }
    }

    /**
     * Writes one setting and updates everything that depends on it.
     *
     * @param \stdClass $cm
     * @param string $field
     * @param mixed $value
     */
    public static function write(\stdClass $cm, string $field, $value): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        if ($field === 'groupmode') {
            set_coursemodule_groupmode($cm->id, (int)$value);
        } else if ($field === 'idnumber') {
            set_coursemodule_idnumber($cm->id, (string)$value);
        } else {
            $update = (object)['id' => $cm->instance, $field => $value];
            if (array_key_exists('timemodified', $DB->get_columns($cm->modname))) {
                $update->timemodified = time();
            }
            $DB->update_record($cm->modname, $update);
            $instance = $DB->get_record($cm->modname, ['id' => $cm->instance]);
            $instance->cmidnumber = $cm->idnumber;
            $instance->coursemodule = $cm->id;
            // Grades and calendar events depend on some settings (maximum grade, due dates).
            require_once($CFG->dirroot . '/mod/' . $cm->modname . '/lib.php');
            $gradefunction = $cm->modname . '_grade_item_update';
            if (function_exists($gradefunction) && plugin_supports('mod', $cm->modname, FEATURE_GRADE_HAS_GRADE, false)) {
                try {
                    $gradefunction($instance);
                } catch (\Throwable $e) {
                    debugging('Grade item update failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            }
            $refresh = $cm->modname . '_refresh_events';
            if (function_exists($refresh)) {
                try {
                    $refresh($cm->course, $instance, $cm);
                } catch (\Throwable $e) {
                    debugging('Calendar refresh failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            }
        }
        rebuild_course_cache($cm->course, true);
        \core\event\course_module_updated::create_from_cm(get_coursemodule_from_id('', $cm->id, 0, false, MUST_EXIST))
            ->trigger();
    }
}
