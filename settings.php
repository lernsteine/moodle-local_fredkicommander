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
 * Admin settings for local_fredkicommander.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_capability('local/fredkicommander:use', context_system::instance())) {
    $ADMIN->add('localplugins', new admin_category(
        'local_fredkicommander_cat',
        get_string('pluginname', 'local_fredkicommander')
    ));

    $ADMIN->add('local_fredkicommander_cat', new admin_externalpage(
        'local_fredkicommander_chat',
        get_string('chatpage', 'local_fredkicommander'),
        new moodle_url('/local/fredkicommander/index.php'),
        'local/fredkicommander:use'
    ));

    $ADMIN->add('local_fredkicommander_cat', new admin_externalpage(
        'local_fredkicommander_log',
        get_string('logpage', 'local_fredkicommander'),
        new moodle_url('/local/fredkicommander/log.php'),
        'local/fredkicommander:viewlog'
    ));
}

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_fredkicommander', get_string('settings', 'local_fredkicommander'));

    $hostinglink = html_writer::link('https://fredki.com', 'fredki.com', ['target' => '_blank', 'rel' => 'noopener']);
    $hostinghint = get_string('hostinghint', 'local_fredkicommander') . ' ' . $hostinglink;
    $hostinghint = html_writer::div($hostinghint, 'alert alert-info mt-2');
    $settings->add(new admin_setting_heading(
        'local_fredkicommander/connection',
        get_string('connection', 'local_fredkicommander'),
        get_string('connection_desc', 'local_fredkicommander') . $hostinghint
    ));

    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/endpoint',
        get_string('endpoint', 'local_fredkicommander'),
        get_string('endpoint_desc', 'local_fredkicommander'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_fredkicommander/apikey',
        get_string('apikey', 'local_fredkicommander'),
        get_string('apikey_desc', 'local_fredkicommander'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/model',
        get_string('model', 'local_fredkicommander'),
        get_string('model_desc', 'local_fredkicommander'),
        'fredki',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/timeout',
        get_string('timeout', 'local_fredkicommander'),
        get_string('timeout_desc', 'local_fredkicommander'),
        180,
        PARAM_INT
    ));

    $settings->add(new admin_setting_heading(
        'local_fredkicommander/contentheading',
        get_string('contentheading', 'local_fredkicommander'),
        get_string('contentheading_desc', 'local_fredkicommander')
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/contentendpoint',
        get_string('contentendpoint', 'local_fredkicommander'),
        get_string('contentendpoint_desc', 'local_fredkicommander'),
        '',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'local_fredkicommander/contentapikey',
        get_string('contentapikey', 'local_fredkicommander'),
        get_string('contentapikey_desc', 'local_fredkicommander'),
        ''
    ));

    $settings->add(new admin_setting_heading(
        'local_fredkicommander/visionheading',
        get_string('visionheading', 'local_fredkicommander'),
        get_string('visionheading_desc', 'local_fredkicommander')
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/visionendpoint',
        get_string('visionendpoint', 'local_fredkicommander'),
        get_string('visionendpoint_desc', 'local_fredkicommander'),
        '',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'local_fredkicommander/visionapikey',
        get_string('visionapikey', 'local_fredkicommander'),
        get_string('visionapikey_desc', 'local_fredkicommander'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/visionmodel',
        get_string('visionmodel', 'local_fredkicommander'),
        get_string('visionmodel_desc', 'local_fredkicommander'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/visionagent',
        get_string('visionagent', 'local_fredkicommander'),
        get_string('visionagent_desc', 'local_fredkicommander'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/nothink',
        get_string('nothink', 'local_fredkicommander'),
        get_string('nothink_desc', 'local_fredkicommander'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/documentchars',
        get_string('documentchars', 'local_fredkicommander'),
        get_string('documentchars_desc', 'local_fredkicommander'),
        12000,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configexecutable(
        'local_fredkicommander/pathtopdftotext',
        get_string('pathtopdftotext', 'local_fredkicommander'),
        get_string('pathtopdftotext_desc', 'local_fredkicommander'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/maxrounds',
        get_string('maxrounds', 'local_fredkicommander'),
        get_string('maxrounds_desc', 'local_fredkicommander'),
        4,
        PARAM_INT
    ));

    // FredKI® chat: knowledge bases and agents in FredKI® through the service account of this site.
    $settings->add(new admin_setting_heading(
        'local_fredkicommander/fredkiheading',
        get_string('fredkiheading', 'local_fredkicommander'),
        get_string('fredkiheading_desc', 'local_fredkicommander')
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/fredkiurl',
        get_string('fredkiurl', 'local_fredkicommander'),
        get_string('fredkiurl_desc', 'local_fredkicommander'),
        '',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/fredkiuser',
        get_string('fredkiuser', 'local_fredkicommander'),
        get_string('fredkiuser_desc', 'local_fredkicommander'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'local_fredkicommander/fredkipassword',
        get_string('fredkipassword', 'local_fredkicommander'),
        get_string('fredkipassword_desc', 'local_fredkicommander'),
        ''
    ));
    // Check the connection, then choose area and models from the lists FredKI® provides.
    $settings->add(new \local_fredkicommander\admin\setting_fredkicheck(
        'local_fredkicommander/fredkicheck',
        get_string('fredkicheck', 'local_fredkicommander'),
        get_string('fredkicheck_desc', 'local_fredkicommander')
    ));
    $settings->add(new \local_fredkicommander\admin\setting_fredkichoice(
        'local_fredkicommander/fredkifolder',
        get_string('fredkifolder', 'local_fredkicommander'),
        get_string('fredkifolder_desc', 'local_fredkicommander'),
        'folder',
        get_string('fredkichoicewhole', 'local_fredkicommander')
    ));
    $settings->add(new \local_fredkicommander\admin\setting_fredkichoice(
        'local_fredkicommander/fredkiembedding',
        get_string('fredkiembedding', 'local_fredkicommander'),
        get_string('fredkiembedding_desc', 'local_fredkicommander'),
        'embedding',
        get_string('fredkichoicefirst', 'local_fredkicommander')
    ));
    $settings->add(new \local_fredkicommander\admin\setting_fredkichoice(
        'local_fredkicommander/fredkillm',
        get_string('fredkillm', 'local_fredkicommander'),
        get_string('fredkillm_desc', 'local_fredkicommander'),
        'llm',
        get_string('fredkichoicefirst', 'local_fredkicommander')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/fredkipublish',
        get_string('fredkipublish', 'local_fredkicommander'),
        get_string('fredkipublish_desc', 'local_fredkicommander'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/fredkiworkspace',
        get_string('fredkiworkspace', 'local_fredkicommander'),
        get_string('fredkiworkspace_desc', 'local_fredkicommander'),
        'default',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/fredkiadminpath',
        get_string('fredkiadminpath', 'local_fredkicommander'),
        get_string('fredkiadminpath_desc', 'local_fredkicommander'),
        '/admin',
        PARAM_PATH
    ));
    $settings->add(new admin_setting_configtext(
        'local_fredkicommander/fredkichatpath',
        get_string('fredkichatpath', 'local_fredkicommander'),
        get_string('fredkichatpath_desc', 'local_fredkicommander'),
        '/chat',
        PARAM_PATH
    ));

    $settings->add(new admin_setting_heading(
        'local_fredkicommander/behaviour',
        get_string('behaviour', 'local_fredkicommander'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/autoexecute',
        get_string('autoexecute', 'local_fredkicommander'),
        get_string('autoexecute_desc', 'local_fredkicommander'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/coursechat',
        get_string('coursechat', 'local_fredkicommander'),
        get_string('coursechat_desc', 'local_fredkicommander'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/quickbutton',
        get_string('quickbutton', 'local_fredkicommander'),
        get_string('quickbutton_desc', 'local_fredkicommander'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/sendpersonal',
        get_string('sendpersonal', 'local_fredkicommander'),
        get_string('sendpersonal_desc', 'local_fredkicommander'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/pseudonymise',
        get_string('pseudonymise', 'local_fredkicommander'),
        get_string('pseudonymise_desc', 'local_fredkicommander'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_fredkicommander/imagesearch',
        get_string('imagesearch', 'local_fredkicommander'),
        get_string('imagesearch_desc', 'local_fredkicommander'),
        0
    ));

    $settings->add(new admin_setting_configtextarea(
        'local_fredkicommander/blockedsettings',
        get_string('blockedsettings', 'local_fredkicommander'),
        get_string('blockedsettings_desc', 'local_fredkicommander'),
        "auth\nregisterauth\nallowbeforeblock\ncurlsecurityblockedhosts\ncurlsecurityallowedport\n" .
        "passwordpolicy\nsiteadmins\nenablewebservices\nenablemobilewebservice"
    ));

    $ADMIN->add('local_fredkicommander_cat', $settings);
    $settings = null; // Already added to our own category.
}
