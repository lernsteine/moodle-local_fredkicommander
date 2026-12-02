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
 * English strings for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['agenterror'] = 'FredKI® could not be reached or sent an unusable answer: {$a}';
$string['agenthtml'] = 'FredKI® answered with a web page instead of data. Please check the endpoint URL in the settings of FredKI® Commander: it must be the API address of the agent ending with /chat/completions (the "Base URL" from the API access of the agent works too). Address used: {$a}';
$string['agentservererror'] = 'The AI model behind FredKI® had a technical problem, even after a second attempt. Please try again in a moment. If this keeps happening, the FredKI® server needs to be checked. Details: {$a}';
$string['agenttimeout'] = 'FredKI® took too long to answer or could not be reached. Please try again, or ask for a smaller step.';
$string['alreadyincohort'] = 'The user is already a member of this site-wide group.';
$string['alreadysynced'] = 'This site-wide group is already enrolled in the course.';
$string['apikey'] = 'API key';
$string['apikey_desc'] = 'Sent as "Authorization: Bearer …".';
$string['autoexecute'] = 'Carry out changes immediately';
$string['autoexecute_desc'] = 'FredKI® carries out its changes right away, without asking for confirmation. Every change is logged and can be undone with one click. If disabled, FredKI® shows a plan that must be confirmed first.';
$string['behaviour'] = 'Behaviour';
$string['blockedsettings'] = 'Protected settings';
$string['blockedsettings_desc'] = 'Settings FredKI® may neither read nor change, one per line, as "name" or "plugin/name". Passwords, keys, tokens and all settings of this plugin are always protected.';
$string['blockexists'] = 'The block "{$a}" is already on this page.';
$string['blocknotallowed'] = 'The block "{$a}" cannot be added here.';
$string['cannotmovecategory'] = 'The category cannot be moved into itself or one of its subcategories.';
$string['cannotsuspend'] = 'You cannot suspend yourself or a site administrator.';
$string['categorynotempty'] = 'The category is no longer empty and is therefore not deleted.';
$string['change'] = 'Change';
$string['chatpage'] = 'FredKI® Commander chat';
$string['closehistory'] = 'Close history';
$string['commander'] = 'Commander';
$string['connection'] = 'Connection to FredKI®';
$string['connection_desc'] = 'FredKI® Commander talks to a FredKI® agent through an OpenAI compatible chat completions endpoint, e.g. an agent of a self-hosted FredKI® installation (https://github.com/lernsteine/FredKI). FredKI® never gets access to Moodle: it only proposes steps, and Moodle runs them with the rights of the logged-in user.';
$string['conversationtoolarge'] = 'This conversation is too long to be saved. Please start a new chat.';
$string['coursechat'] = 'Chat in courses';
$string['coursechat_desc'] = 'Offer FredKI® Commander in the course menu to users with the capability local/fredkicommander:use (by default teachers). There, only the current course can be changed.';
$string['coursechatdisabled'] = 'FredKI® Commander is not available in courses.';
$string['coursenotempty'] = 'The course already has participants and is therefore not deleted.';
$string['deleteconversation'] = 'Delete conversation';
$string['discard'] = 'Discard';
$string['discarded'] = 'Plan discarded.';
$string['done_activity_hide'] = '"{$a->name}" is now hidden.';
$string['done_activity_show'] = '"{$a->name}" is now visible.';
$string['done_add_activity'] = '{$a->type} "{$a->name}" added to "{$a->course}".';
$string['done_add_block'] = 'Block "{$a->block}" added to "{$a->course}".';
$string['done_add_section'] = 'Section "{$a->name}" added to "{$a->course}".';
$string['done_cohort_add'] = '{$a->user} added to "{$a->cohort}".';
$string['done_cohort_remove'] = '{$a->user} removed from "{$a->cohort}".';
$string['done_create_category'] = 'Category "{$a}" created.';
$string['done_create_cohort'] = 'Site-wide group "{$a}" created.';
$string['done_create_course'] = 'Course "{$a}" created.';
$string['done_create_event'] = 'Event "{$a->name}" on {$a->start} added to the calendar ({$a->where}).';
$string['done_create_group'] = 'Group "{$a->name}" created in "{$a->course}".';
$string['done_create_user'] = 'User {$a} created, password sent by email.';
$string['done_disable_plugin'] = 'Plugin "{$a}" disabled.';
$string['done_enable_plugin'] = 'Plugin "{$a}" enabled.';
$string['done_enrol_cohort'] = 'Site-wide group "{$a->cohort}" enrolled in "{$a->course}" as {$a->role}.';
$string['done_enrol_user'] = '{$a->user} enrolled in "{$a->course}" as {$a->role}.';
$string['done_enrolmethod_off'] = '"{$a->method}" is off in "{$a->course}".';
$string['done_enrolmethod_on'] = '"{$a->method}" is on in "{$a->course}".';
$string['done_group_add'] = '{$a->user} added to the group "{$a->group}".';
$string['done_group_remove'] = '{$a->user} removed from the group "{$a->group}".';
$string['done_rename_activity'] = '"{$a->old}" is now called "{$a->new}".';
$string['done_role_assign'] = '{$a->user} now has the role {$a->role} in {$a->where}.';
$string['done_role_unassign'] = '{$a->user} no longer has the role {$a->role} in {$a->where}.';
$string['done_set_setting'] = 'Setting "{$a->title}" is now "{$a->new}".';
$string['done_unenrol_user'] = '{$a->user} unenrolled from "{$a->course}".';
$string['done_update_activity_setting'] = '"{$a->activity}": {$a->setting} is now "{$a->value}".';
$string['done_update_category'] = 'Category "{$a->category}" changed: {$a->changes}';
$string['done_update_course'] = 'Course "{$a->course}" changed: {$a->changes}';
$string['done_update_section'] = 'Section {$a->section} in "{$a->course}" changed.';
$string['done_update_user'] = 'User {$a->user} changed: {$a->changes}';
$string['emptyreply'] = 'FredKI® did not send an answer. Please rephrase your instruction.';
$string['endpoint'] = 'Endpoint URL';
$string['endpoint_desc'] = 'API address of the agent, e.g. https://fredki.example.com/chat/api/AGENT-ID/chat/completions. The "Base URL" from the API access of the agent works too, /chat/completions is added automatically.';
$string['enrolmethoddisabled'] = 'The enrolment method "{$a}" is disabled for the whole site. Enable it first (plugin enrol_{$a}).';
$string['errordetails'] = 'Technical details';
$string['execute'] = 'Carry out';
$string['executed'] = 'Done.';
$string['executing'] = 'Carrying out …';
$string['formatnotfound'] = 'Course format "{$a}" is not installed.';
$string['fredki'] = 'FredKI®';
$string['fredkicommander:use'] = 'Use FredKI® Commander (changes are still limited to the user\'s own rights)';
$string['fredkicommander:viewlog'] = 'View and revert all FredKI® Commander changes';
$string['history'] = 'History';
$string['historyempty'] = 'No earlier conversations yet.';
$string['hostinghint'] = 'No AI system yet? FredKI® is open source on GitHub (github.com/lernsteine/FredKI). Or let LERNSTEINE® host FredKI® for you, ready to use with FredKI® Commander:';
$string['instruction'] = 'Your instruction';
$string['introcourse'] = 'What should I set up in the course "{$a}"?';
$string['introsite'] = 'What should I set up in Moodle for you?';
$string['invalidarg'] = 'Invalid value for "{$a}".';
$string['invalidchoice'] = 'This value is not allowed. Possible values: {$a}';
$string['invalidcontext'] = 'FredKI® Commander only works for the whole site or for a course.';
$string['invaliddate'] = 'Invalid date "{$a}", expected YYYY-MM-DD.';
$string['loginfo'] = 'All changes made with FredKI® Commander. Changes can be undone as long as nothing depends on them.';
$string['logpage'] = 'Change log';
$string['lookedup'] = 'Looked up:';
$string['maxrounds'] = 'Look-up rounds';
$string['maxrounds_desc'] = 'How many times FredKI® may look something up in Moodle before answering one instruction (1–10).';
$string['missingarg'] = 'Missing value: {$a}';
$string['model'] = 'Model';
$string['model_desc'] = 'Model name sent with each request. FredKI® ignores it; other endpoints may need it.';
$string['newchat'] = 'New chat';
$string['nochanges'] = 'Nothing to change.';
$string['nolog'] = 'No changes yet.';
$string['nomanualenrol'] = 'Manual enrolment is not enabled in this course.';
$string['notconfigured'] = 'The connection to FredKI® is not set up yet.';
$string['notenrolled'] = 'The user is not enrolled in this course.';
$string['notincohort'] = 'The user is not a member of this site-wide group.';
$string['notmanuallyenrolled'] = 'The user is not manually enrolled in this course.';
$string['notrevertible'] = 'This change cannot be undone.';
$string['openfull'] = 'Open as full page';
$string['placeholdermissing'] = 'The value {$a} from an earlier step is missing.';
$string['planblocked'] = 'This plan cannot be carried out as it is. Tell FredKI® what to change.';
$string['planheading'] = 'Proposed changes';
$string['plugincannotdisable'] = 'Plugins of this type cannot be enabled or disabled: {$a}';
$string['pluginname'] = 'FredKI® Commander';
$string['pluginnotfound'] = 'Plugin not found or not enabled: {$a}';
$string['pluginprotected'] = 'FredKI® may not switch this plugin: {$a}';
$string['previewlater'] = '{$a->tool} {$a->args} – uses the result of an earlier step';
$string['privacy:metadata:conv'] = 'Chat history (Chronik): the conversations of a user with FredKI® Commander.';
$string['privacy:metadata:conv:data'] = 'Messages, looked up data and results of the conversation.';
$string['privacy:metadata:conv:timemodified'] = 'Time of the last message.';
$string['privacy:metadata:conv:title'] = 'Title of the conversation (the first instruction).';
$string['privacy:metadata:conv:userid'] = 'The user the conversation belongs to.';
$string['privacy:metadata:fredki'] = 'Instructions are sent to the FredKI® agent configured by the site administrator (e.g. a self-hosted FredKI® installation) to work out the steps.';
$string['privacy:metadata:fredki:history'] = 'The earlier messages of the current chat.';
$string['privacy:metadata:fredki:message'] = 'The instruction of the user.';
$string['privacy:metadata:fredki:moodledata'] = 'Data FredKI® looks up, e.g. course structure, setting values and names of users (email addresses only if enabled).';
$string['privacy:metadata:log'] = 'Log of the changes a user carried out with FredKI® Commander.';
$string['privacy:metadata:log:args'] = 'The values of the change, e.g. names of courses or users.';
$string['privacy:metadata:log:summary'] = 'Description of the change.';
$string['privacy:metadata:log:timecreated'] = 'Time of the change.';
$string['privacy:metadata:log:tool'] = 'The kind of change.';
$string['privacy:metadata:log:userid'] = 'The user who confirmed the change.';
$string['quickbutton'] = 'Quick access button';
$string['quickbutton_desc'] = 'Shows a small, discreet button in the bottom left corner of every page that opens FredKI® Commander. In a course it opens the course chat. Only users who may use FredKI® Commander see it.';
$string['quicklinkcourse'] = 'FredKI® Commander for this course';
$string['quicklinksite'] = 'FredKI® Commander';
$string['rawanswer'] = 'What FredKI® sent (only visible to administrators)';
$string['readonlyhere'] = 'The tool {$a} cannot be used here.';
$string['reverted'] = 'Undone: {$a}';
$string['rolenotassignable'] = 'You cannot assign the role "{$a}" here.';
$string['scopeswitched'] = 'Now working on:';
$string['scopetabcourse'] = 'This course';
$string['scopetabsite'] = 'Website';
$string['sectionnotfound'] = 'Section {$a} does not exist.';
$string['send'] = 'Send';
$string['sendpersonal'] = 'Send email addresses and usernames to FredKI®';
$string['sendpersonal_desc'] = 'If disabled, FredKI® only sees user ids and names when it looks up users. Searching by email address still works.';
$string['settingerror'] = 'The setting was not saved: {$a}';
$string['settingnotfound'] = 'Setting not found or not accessible: {$a}';
$string['settingprotected'] = 'This setting is protected: {$a}';
$string['settings'] = 'Settings';
$string['stateactive'] = 'active';
$string['statedisabled'] = 'currently disabled';
$string['stateenabled'] = 'currently enabled';
$string['statesuspended'] = 'suspended';
$string['status_done'] = 'Done';
$string['status_failed'] = 'Failed';
$string['status_reverted'] = 'Undone';
$string['stepfailed'] = 'Not carried out:';
$string['stopped'] = 'Stopped after an error. The steps before it were carried out.';
$string['thinking'] = 'FredKI® is thinking …';
$string['timeout'] = 'Timeout (seconds)';
$string['timeout_desc'] = 'How long to wait for one answer of FredKI®.';
$string['tool_activity_hide'] = 'Hide "{$a->name}" in "{$a->course}"';
$string['tool_activity_show'] = 'Show "{$a->name}" in "{$a->course}"';
$string['tool_add_activity'] = 'Add {$a->type} "{$a->name}" to "{$a->section}" in "{$a->course}"';
$string['tool_add_block'] = 'Add block "{$a->block}" to "{$a->course}"';
$string['tool_add_section'] = 'Add section "{$a->name}" to "{$a->course}"';
$string['tool_cohort_add'] = 'Add {$a->user} to the site-wide group "{$a->cohort}"';
$string['tool_cohort_remove'] = 'Remove {$a->user} from the site-wide group "{$a->cohort}"';
$string['tool_course_overview'] = 'Structure of course {$a}';
$string['tool_create_category'] = 'Create category "{$a->name}" in "{$a->parent}"';
$string['tool_create_cohort'] = 'Create site-wide group "{$a}"';
$string['tool_create_course'] = 'Create course "{$a->fullname}" ({$a->shortname}) in "{$a->category}", format {$a->format}';
$string['tool_create_event'] = 'Add the event "{$a->name}" on {$a->start} to the calendar ({$a->where})';
$string['tool_create_group'] = 'Create group "{$a->name}" in "{$a->course}"';
$string['tool_create_user'] = 'Create user {$a->name} ({$a->email}, username {$a->username}); the password is sent by email';
$string['tool_disable_plugin'] = 'Disable plugin "{$a->pluginname}" ({$a->component}, {$a->state})';
$string['tool_enable_plugin'] = 'Enable plugin "{$a->pluginname}" ({$a->component}, {$a->state})';
$string['tool_enrol_cohort'] = 'Enrol the site-wide group "{$a->cohort}" in "{$a->course}" as {$a->role}';
$string['tool_enrol_user'] = 'Enrol {$a->user} in "{$a->course}" as {$a->role}';
$string['tool_enrolmethod_off'] = 'Switch off "{$a->method}" in "{$a->course}"';
$string['tool_enrolmethod_on'] = 'Switch on "{$a->method}" in "{$a->course}"';
$string['tool_find_users'] = 'Users "{$a}"';
$string['tool_get_activity_settings'] = 'Read the settings of activity {$a}';
$string['tool_get_setting'] = 'Setting {$a}';
$string['tool_group_add'] = 'Add {$a->user} to the group "{$a->group}"';
$string['tool_group_remove'] = 'Remove {$a->user} from the group "{$a->group}"';
$string['tool_list_categories'] = 'Course categories';
$string['tool_list_cohorts'] = 'Site-wide groups "{$a}"';
$string['tool_list_courses'] = 'Courses "{$a}"';
$string['tool_rename_activity'] = 'Rename "{$a->old}" to "{$a->new}"';
$string['tool_role_assign'] = 'Give {$a->user} the role {$a->role} in {$a->where}';
$string['tool_role_unassign'] = 'Take the role {$a->role} in {$a->where} from {$a->user}';
$string['tool_search_settings'] = 'Settings matching "{$a}"';
$string['tool_set_setting'] = 'Change setting "{$a->title}" ({$a->name}) from "{$a->old}" to "{$a->new}"';
$string['tool_unenrol_user'] = 'Unenrol {$a->user} from "{$a->course}"';
$string['tool_update_activity_setting'] = '"{$a->activity}": set {$a->setting} to "{$a->value}"';
$string['tool_update_category'] = 'Change category "{$a->category}": {$a->changes}';
$string['tool_update_course'] = 'Change course "{$a->course}": {$a->changes}';
$string['tool_update_section'] = 'Change section "{$a->section}" in "{$a->course}": {$a->changes}';
$string['tool_update_user'] = 'Change user {$a->user}: {$a->changes}';
$string['toolname_add_activity'] = 'Add content';
$string['toolname_add_block'] = 'Add block';
$string['toolname_add_section'] = 'Add section';
$string['toolname_cohort_member'] = 'Site-wide group members';
$string['toolname_create_category'] = 'Create category';
$string['toolname_create_cohort'] = 'Create site-wide group';
$string['toolname_create_course'] = 'Create course';
$string['toolname_create_event'] = 'Add calendar event';
$string['toolname_create_group'] = 'Create group';
$string['toolname_create_user'] = 'Create user';
$string['toolname_enrol_cohort'] = 'Enrol site-wide group';
$string['toolname_enrol_user'] = 'Enrol user';
$string['toolname_get_activity_settings'] = 'Read activity settings';
$string['toolname_group_member'] = 'Group members';
$string['toolname_rename_activity'] = 'Rename activity';
$string['toolname_role_assignment'] = 'Give or take a role';
$string['toolname_set_activity_visibility'] = 'Show or hide activity';
$string['toolname_set_enrol_method'] = 'Enrolment method';
$string['toolname_set_setting'] = 'Change setting';
$string['toolname_toggle_plugin'] = 'Enable/disable plugin';
$string['toolname_unenrol_user'] = 'Unenrol user';
$string['toolname_update_activity_setting'] = 'Change activity setting';
$string['toolname_update_category'] = 'Change category';
$string['toolname_update_course'] = 'Change course';
$string['toolname_update_section'] = 'Change section';
$string['toolname_update_user'] = 'Change user';
$string['toolnotavailable'] = 'You may not use "{$a}" here.';
$string['toplevel'] = 'Top level';
$string['typenotsupported'] = 'Type "{$a}" is not supported.';
$string['undo'] = 'Undo';
$string['unknownactivitysetting'] = 'The activity type "{$a->type}" has no setting "{$a->field}" that FredKI® may change.';
$string['useractive'] = 'The user has already logged in and is therefore not deleted.';
$string['where'] = 'Where';
$string['wrongcourse'] = 'Only the current course can be changed here.';
$string['you'] = 'You';
