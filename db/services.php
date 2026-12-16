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
 * AJAX functions for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_fredkicommander_fredki_check' => [
        'classname' => \local_fredkicommander\external\fredki_check::class,
        'description' => 'Check the connection to FredKI® and list its folders and models (settings page).',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'moodle/site:config',
    ],
    'local_fredkicommander_chat' => [
        'classname' => \local_fredkicommander\external\chat::class,
        'description' => 'Send an instruction to FredKI, get a reply and a plan (carried out right away if configured).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_fredkicommander_execute' => [
        'classname' => \local_fredkicommander\external\execute_plan::class,
        'description' => 'Execute a confirmed plan of changes.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_fredkicommander_revert' => [
        'classname' => \local_fredkicommander\external\revert::class,
        'description' => 'Revert one logged change.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_fredkicommander_questions' => [
        'classname' => \local_fredkicommander\external\questions::class,
        'description' => 'Quiz questions from the attached document: start the background job, its progress, stop it.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
    ],
    'local_fredkicommander_history' => [
        'classname' => \local_fredkicommander\external\history::class,
        'description' => 'Chat history of the current user: list, load, save and delete conversations.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
