<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Part of the local_aiquizremedial plugin.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_aiquizremedial', get_string('pluginname', 'local_aiquizremedial'));

    $settings->add(new admin_setting_heading(
        'local_aiquizremedial/generalheading',
        get_string('general_heading', 'local_aiquizremedial'),
        get_string('general_heading_desc', 'local_aiquizremedial')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/enabled',
        get_string('enabled', 'local_aiquizremedial'),
        get_string('enabled_desc', 'local_aiquizremedial'),
        0
    ));

    // Version 1.3.1: choose which activity types remedial learning applies to — none, one or both.
    $kclabel = get_string('source_knowledgecheck', 'local_aiquizremedial');
    if (!file_exists($CFG->dirroot . '/mod/aiknowledgecheck/version.php')) {
        $kclabel .= ' ' . get_string('source_notinstalled', 'local_aiquizremedial');
    }
    $settings->add(new admin_setting_configmulticheckbox(
        'local_aiquizremedial/sources',
        get_string('sources', 'local_aiquizremedial'),
        get_string('sources_desc', 'local_aiquizremedial'),
        ['quiz' => 1, 'knowledgecheck' => 1],
        [
            'quiz'           => get_string('source_quiz', 'local_aiquizremedial'),
            'knowledgecheck' => $kclabel,
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/showonquizreview',
        get_string('showonquizreview', 'local_aiquizremedial'),
        get_string('showonquizreview_desc', 'local_aiquizremedial'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/showonquizview',
        get_string('showonquizview', 'local_aiquizremedial'),
        get_string('showonquizview_desc', 'local_aiquizremedial'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/showoncoursepage',
        get_string('showoncoursepage', 'local_aiquizremedial'),
        get_string('showoncoursepage_desc', 'local_aiquizremedial'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/includeunanswered',
        get_string('includeunanswered', 'local_aiquizremedial'),
        get_string('includeunanswered_desc', 'local_aiquizremedial'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'local_aiquizremedial/connectionheading',
        get_string('connection_heading', 'local_aiquizremedial'),
        get_string('connection_heading_desc', 'local_aiquizremedial')
    ));

    $centralconfigstatus = '';
    $aiconfiglib = $CFG->dirroot . '/local/aiconfig/lib.php';
    if (file_exists($aiconfiglib)) {
        require_once($aiconfiglib);
        $centralsiteid = function_exists('local_aiconfig_get_siteid') ? local_aiconfig_get_siteid() : '';
        $centralapikey = function_exists('local_aiconfig_get_apikey') ? local_aiconfig_get_apikey() : '';
        if (!empty($centralsiteid) && !empty($centralapikey)) {
            $centralconfigstatus = '<div style="background:#d4edda;border:1px solid #c3e6cb;padding:10px 14px;'
                . 'border-radius:4px;margin-bottom:12px;">'
                . '<strong>&#10004; Central Config active</strong> &mdash; Site ID and API Key are being provided by '
                . 'AI Grader Central Config (<code>local_aiconfig</code>). '
                . 'The fields below are optional overrides.</div>';
        } else {
            $centralconfigstatus = '<div style="background:#fff3cd;border:1px solid #ffeaa7;padding:10px 14px;'
                . 'border-radius:4px;margin-bottom:12px;">'
                . '<strong>&#9888; Central Config installed but incomplete</strong> &mdash; '
                . 'Please configure Site ID and API Key in '
                . '<a href="' . $CFG->wwwroot . '/admin/settings.php?section=local_aiconfig">AI Grader Central Config</a>, '
                . 'or enter them below as local overrides.</div>';
        }
    } else {
        $centralconfigstatus = '<div style="background:#f8f9fa;border:1px solid #dee2e6;padding:10px 14px;'
            . 'border-radius:4px;margin-bottom:12px;">'
            . '<strong>Central Config not installed</strong> &mdash; Install <a href="' . $CFG->wwwroot
            . '/admin/search.php#local_aiconfig">AI Grader Central Config</a> '
            . 'to share Site ID and API Key across all AI Grader plugins, or enter them below.</div>';
    }

    // Bring your own AI: say which parts run on the site's own AI.
    $ownparts = [];
    foreach (['text' => 'byok_part_text', 'voice' => 'byok_part_voice', 'image' => 'byok_part_image'] as $service => $key) {
        if (\local_aiquizremedial\byok::uses($service)) {
            $ownparts[] = get_string($key, 'local_aiquizremedial');
        }
    }
    if (\local_aiquizremedial\byok::uses_translation()) {
        $ownparts[] = get_string('byok_part_translation', 'local_aiquizremedial');
    }
    if ($ownparts) {
        $ownicon = \html_writer::tag('i', '', ['class' => 'fa fa-microchip me-2', 'aria-hidden' => 'true']);
        $owntext = s(get_string('byok_settings', 'local_aiquizremedial', implode(', ', $ownparts)));
        $ownalert = \html_writer::div($ownicon . $owntext, 'alert alert-success d-flex align-items-center py-2');
        $centralconfigstatus = $ownalert . $centralconfigstatus;
    }

    $settings->add(new admin_setting_heading(
        'local_aiquizremedial/centralconfigstatus',
        '',
        $centralconfigstatus
    ));

    $settings->add(new admin_setting_configtext(
        'local_aiquizremedial/siteid',
        get_string('siteid', 'local_aiquizremedial'),
        get_string('siteid_desc', 'local_aiquizremedial'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'local_aiquizremedial/apikey',
        get_string('apikey', 'local_aiquizremedial'),
        get_string('apikey_desc', 'local_aiquizremedial'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_heading(
        'local_aiquizremedial/featuresheading',
        get_string('features_heading', 'local_aiquizremedial'),
        get_string('features_heading_desc', 'local_aiquizremedial')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/enablevoiceover',
        get_string('enablevoiceover', 'local_aiquizremedial'),
        get_string('enablevoiceover_desc', 'local_aiquizremedial'),
        1
    ));

    $settings->add(new admin_setting_configselect(
        'local_aiquizremedial/voiceoverplayback',
        get_string('voiceoverplayback', 'local_aiquizremedial'),
        get_string('voiceoverplayback_desc', 'local_aiquizremedial'),
        'manual',
        [
            'manual' => get_string('voiceoverplayback_manual', 'local_aiquizremedial'),
            'auto'   => get_string('voiceoverplayback_auto', 'local_aiquizremedial'),
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_aiquizremedial/enableimages',
        get_string('enableimages', 'local_aiquizremedial'),
        get_string('enableimages_desc', 'local_aiquizremedial'),
        0
    ));

    $settings->add(new admin_setting_configmulticheckbox(
        'local_aiquizremedial/extra_languages',
        get_string('extra_languages', 'local_aiquizremedial'),
        get_string('extra_languages_desc', 'local_aiquizremedial'),
        [],
        [
            'fr' => get_string('lang_fr', 'local_aiquizremedial'),
            'es' => get_string('lang_es', 'local_aiquizremedial'),
            'zh' => get_string('lang_zh', 'local_aiquizremedial'),
            'ar' => get_string('lang_ar', 'local_aiquizremedial'),
            'pt' => get_string('lang_pt', 'local_aiquizremedial'),
            'de' => get_string('lang_de', 'local_aiquizremedial'),
            'ja' => get_string('lang_ja', 'local_aiquizremedial'),
            'ko' => get_string('lang_ko', 'local_aiquizremedial'),
            'vi' => get_string('lang_vi', 'local_aiquizremedial'),
            'hi' => get_string('lang_hi', 'local_aiquizremedial'),
            'id' => get_string('lang_id', 'local_aiquizremedial'),
            'it' => get_string('lang_it', 'local_aiquizremedial'),
        ]
    ));

    // Version 1.5.0: Quiz Insights and Suggested actions.
    $settings->add(new admin_setting_heading(
        'local_aiquizremedial/insightsheading',
        get_string('insights_heading', 'local_aiquizremedial'),
        get_string('insights_heading_desc', 'local_aiquizremedial')
    ));
    $settings->add(new admin_setting_configselect(
        'local_aiquizremedial/insights_window',
        get_string('insights_window', 'local_aiquizremedial'),
        get_string('insights_window_desc', 'local_aiquizremedial'),
        90,
        [30 => get_string('numdays', '', 30), 60 => get_string('numdays', '', 60), 90 => get_string('numdays', '', 90),
            180 => get_string('numdays', '', 180), 365 => get_string('numdays', '', 365)]
    ));
    $settings->add(new admin_setting_configselect(
        'local_aiquizremedial/insights_history',
        get_string('insights_history', 'local_aiquizremedial'),
        get_string('insights_history_desc', 'local_aiquizremedial'),
        365,
        [90 => get_string('numdays', '', 90), 180 => get_string('numdays', '', 180), 365 => get_string('numdays', '', 365),
            730 => get_string('numdays', '', 730)]
    ));
    foreach (\local_aiquizremedial\insights\rules::catalogue() as $ruleid => $rule) {
        $rulename = get_string('rule_' . $ruleid . '_name', 'local_aiquizremedial');
        $settings->add(new admin_setting_heading(
            'local_aiquizremedial/rule_' . $ruleid . '_heading',
            $ruleid . ' · ' . $rulename,
            get_string('rule_' . $ruleid . '_desc', 'local_aiquizremedial')
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_aiquizremedial/rule_' . $ruleid . '_enabled',
            get_string('rule_enabled', 'local_aiquizremedial', $ruleid),
            '',
            1
        ));
        foreach ($rule['params'] as $param => $default) {
            $settings->add(new admin_setting_configtext(
                'local_aiquizremedial/rule_' . $ruleid . '_' . $param,
                get_string('param_' . $param, 'local_aiquizremedial') . ' (' . $ruleid . ')',
                get_string('param_default', 'local_aiquizremedial', $default),
                $default,
                PARAM_FLOAT,
                6
            ));
        }
    }

    $ADMIN->add('localplugins', $settings);
}

// Version 1.3.0: cross-course remedial learning report under Site administration > Reports.
$ADMIN->add('reports', new admin_externalpage(
    'local_aiquizremedial_report',
    get_string('reporttitle', 'local_aiquizremedial'),
    new moodle_url('/local/aiquizremedial/insights.php'),
    'local/aiquizremedial:viewall'
));
