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
 * Access to admin settings through the normal admin tree.
 *
 * Going through the admin tree means: only settings that exist on a settings
 * page the user can open, normal validation, config log entries and the
 * usual "updated" callbacks.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_helper {
    /**
     * Loads the admin tree.
     *
     * @return \admin_root
     */
    public static function root(): \admin_root {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        return admin_get_root();
    }

    /**
     * All settings on pages the user can open.
     *
     * @return array of [\admin_setting, \admin_settingpage page]
     */
    public static function all(): array {
        $all = [];
        self::collect(static::root(), $all);
        return $all;
    }

    /**
     * Walks the admin tree.
     *
     * @param \part_of_admin_tree $node
     * @param array $all
     */
    protected static function collect($node, array &$all): void {
        if ($node instanceof \admin_settingpage) {
            if (!$node->check_access()) {
                return;
            }
            foreach ($node->settings as $setting) {
                if (!empty($setting->name) && !($setting instanceof \admin_setting_heading)) {
                    $all[] = [$setting, $node];
                }
            }
        } else if ($node instanceof \admin_category) {
            foreach ($node->get_children() as $child) {
                self::collect($child, $all);
            }
        }
    }

    /**
     * Searches settings the user can access.
     *
     * Works with technical names ("forcelogin"), single words in any order
     * and in English or in the language of the site, because the titles are
     * translated but the technical names are not.
     *
     * @param string $query
     * @param int $limit
     * @return array of [\admin_setting, \admin_settingpage page]
     */
    public static function search(string $query, int $limit = 25): array {
        $query = \core_text::strtolower(trim($query));
        $compact = preg_replace('/[\s\-_.\/]+/u', '', $query);
        $words = array_filter(
            preg_split('/[\s,;\/]+/u', $query, -1, PREG_SPLIT_NO_EMPTY),
            fn($w) => \core_text::strlen($w) >= 3
        );
        if ($compact === '') {
            return [];
        }
        $scored = [];
        foreach (static::all() as [$setting, $page]) {
            $name = \core_text::strtolower($setting->name);
            $plugin = \core_text::strtolower((string)$setting->plugin);
            $title = \core_text::strtolower(strip_tags((string)$setting->visiblename));
            $text = $title . ' ' . \core_text::strtolower(strip_tags((string)$setting->description));
            $score = 0;
            if ($name === $compact || $plugin . '/' . $name === $query) {
                $score += 100;
            } else if (strpos($name, $compact) !== false) {
                $score += 40;
            }
            if (strpos(preg_replace('/[\s\-_]+/u', '', $title), $compact) !== false) {
                $score += 30;
            }
            foreach ($words as $word) {
                if (strpos($name, $word) !== false) {
                    $score += 15;
                } else if (strpos($text, $word) !== false) {
                    $score += 8;
                }
            }
            if ($score > 0) {
                $scored[] = [$score, $setting, $page];
            }
        }
        usort($scored, fn($a, $b) => $b[0] <=> $a[0]);
        return array_map(fn($item) => [$item[1], $item[2]], array_slice($scored, 0, $limit));
    }

    /**
     * Finds exactly one setting.
     *
     * @param string $name setting name
     * @param string $plugin plugin, '' or 'moodle' for core
     * @return \admin_setting
     */
    public static function find(string $name, string $plugin): \admin_setting {
        $plugin = ($plugin === 'moodle' || $plugin === 'core') ? '' : $plugin;
        foreach (static::all() as [$setting, $page]) {
            if ($setting->name === $name && (string)$setting->plugin === $plugin) {
                return $setting;
            }
        }
        throw new moodle_exception('settingnotfound', 'local_fredkicommander', '', ($plugin ? $plugin . '/' : '') . $name);
    }

    /**
     * Whether FredKI may neither read nor change a setting.
     *
     * @param \admin_setting $setting
     * @return bool
     */
    public static function is_blocked(\admin_setting $setting): bool {
        $name = $setting->name;
        $plugin = (string)$setting->plugin;
        if ($plugin === 'local_fredkicommander') {
            return true; // FredKI must never change its own connection or limits.
        }
        if (
            $setting instanceof \admin_setting_configpasswordunmask
                || $setting instanceof \admin_setting_configpasswordunmask_with_advanced
        ) {
            return true;
        }
        if (preg_match('/(pass|secret|token|apikey|api_key|salt|privatekey|private_key|credential)/i', $name)) {
            return true;
        }
        $blocked = preg_split('/\s+/', (string)get_config('local_fredkicommander', 'blockedsettings'), -1, PREG_SPLIT_NO_EMPTY);
        $full = ($plugin ? $plugin . '/' : '') . $name;
        return in_array($name, $blocked, true) || in_array($full, $blocked, true);
    }

    /**
     * Current value as plain data.
     *
     * @param \admin_setting $setting
     * @return mixed
     */
    public static function value(\admin_setting $setting) {
        return $setting->get_setting();
    }

    /**
     * Value as text for previews.
     *
     * @param mixed $value
     * @return string
     */
    public static function to_text($value): string {
        if ($value === null) {
            return '–';
        }
        if (is_array($value)) {
            $islist = array_keys($value) === range(0, count($value) - 1);
            $items = $islist ? $value : array_keys(array_filter($value));
            return $items ? implode(', ', array_map('strval', $items)) : '–';
        }
        return shorten_text((string)$value, 120);
    }

    /**
     * Converts a text value from FredKI into what the setting expects.
     *
     * @param \admin_setting $setting
     * @param mixed $value
     * @return mixed
     */
    public static function prepare($setting, $value) {
        if (is_array($value)) {
            return $value;
        }
        if ($setting instanceof \admin_setting_configmulticheckbox) {
            $result = [];
            foreach (preg_split('/\s*,\s*/', (string)$value, -1, PREG_SPLIT_NO_EMPTY) as $key) {
                $result[$key] = '1';
            }
            return $result;
        }
        if ($setting instanceof \admin_setting_configmultiselect) {
            return preg_split('/\s*,\s*/', (string)$value, -1, PREG_SPLIT_NO_EMPTY);
        }
        if ($setting instanceof \admin_setting_configcheckbox) {
            return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on', 'ja'], true)
                ? $setting->yes : $setting->no;
        }
        return (string)$value;
    }

    /**
     * Writes a setting like the admin settings page does.
     *
     * @param \admin_setting $setting
     * @param mixed $value
     */
    public static function write(\admin_setting $setting, $value): void {
        $error = $setting->write_setting($value);
        if ($error !== '' && $error !== true && $error !== null) {
            throw new moodle_exception('settingerror', 'local_fredkicommander', '', $error);
        }
        $callback = $setting->updatedcallback ?? null;
        if (!empty($callback) && is_callable($callback)) {
            $callback($setting->get_full_name());
        }
    }

    /**
     * Choices of a select setting, if any.
     *
     * @param \admin_setting $setting
     * @return array|null
     */
    public static function choices(\admin_setting $setting): ?array {
        if (method_exists($setting, 'load_choices')) {
            $setting->load_choices();
        }
        if (property_exists($setting, 'choices') && is_array($setting->choices)) {
            $choices = [];
            foreach (array_slice($setting->choices, 0, 60, true) as $key => $label) {
                $choices[(string)$key] = is_string($label) ? shorten_text(strip_tags($label), 60) : (string)$key;
            }
            return $choices;
        }
        return null;
    }
}
