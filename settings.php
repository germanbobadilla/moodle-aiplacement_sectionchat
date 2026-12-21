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
 * Site settings. Loaded by \core\plugininfo\aiplacement::load_settings().
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use aiplacement_sectionchat\local\claude_client;
use aiplacement_sectionchat\output\tutor_ui;

if ($hassiteconfig) {
    $component = 'aiplacement_sectionchat';

    $settings->add(new admin_setting_heading("$component/apiheading", get_string('settings_api', $component), ''));
    $settings->add(new admin_setting_configpasswordunmask("$component/apikey",
        get_string('settings_apikey', $component), get_string('settings_apikey_desc', $component), ''));
    $settings->add(new admin_setting_configselect("$component/model",
        get_string('settings_model', $component), get_string('settings_model_desc', $component),
        claude_client::DEFAULT_MODEL, [
            'claude-haiku-5-5' => get_string('model_haiku', $component),
            'claude-sonnet-5-5' => get_string('model_sonnet', $component),
            'claude-opus-5-5' => get_string('model_opus', $component),
        ]));
    $settings->add(new admin_setting_configselect("$component/effort",
        get_string('settings_effort', $component), get_string('settings_effort_desc', $component),
        'low', ['low' => 'low', 'medium' => 'medium', 'high' => 'high']));
    $settings->add(new admin_setting_configtext("$component/maxtokens",
        get_string('settings_maxtokens', $component), get_string('settings_maxtokens_desc', $component), 2048, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/endpoint",
        get_string('settings_endpoint', $component), get_string('settings_endpoint_desc', $component),
        claude_client::DEFAULT_ENDPOINT, PARAM_URL));

    $settings->add(new admin_setting_heading("$component/appearanceheading", get_string('settings_appearance', $component),
        get_string('settings_appearance_desc', $component)));
    $settings->add(new admin_setting_configselect("$component/panelstyle",
        get_string('settings_panelstyle', $component), get_string('settings_panelstyle_desc', $component), 'glass', [
            'glass' => get_string('panelstyle_glass', $component),
            'solid' => get_string('panelstyle_solid', $component),
        ]));
    $settings->add(new admin_setting_configtext("$component/panelwidth",
        get_string('settings_panelwidth', $component), get_string('settings_panelwidth_desc', $component),
        tutor_ui::DEFAULT_WIDTH, PARAM_INT));
    $settings->add(new admin_setting_configcolourpicker("$component/accent1",
        get_string('settings_accent1', $component), get_string('settings_accent1_desc', $component), tutor_ui::DEFAULT_ACCENT1));
    $settings->add(new admin_setting_configcolourpicker("$component/accent2",
        get_string('settings_accent2', $component), get_string('settings_accent2_desc', $component), tutor_ui::DEFAULT_ACCENT2));
    $settings->add(new admin_setting_configselect("$component/font",
        get_string('settings_font', $component), get_string('settings_font_desc', $component), 'theme', [
            'theme' => get_string('font_theme', $component),
            'system' => get_string('font_system', $component),
            'serif' => get_string('font_serif', $component),
            'mono' => get_string('font_mono', $component),
        ]));
    $settings->add(new admin_setting_configselect("$component/fontsize",
        get_string('settings_fontsize', $component), get_string('settings_fontsize_desc', $component), 'normal', [
            'small' => get_string('fontsize_small', $component),
            'normal' => get_string('fontsize_normal', $component),
            'large' => get_string('fontsize_large', $component),
            'xlarge' => get_string('fontsize_xlarge', $component),
        ]));

    $settings->add(new admin_setting_heading("$component/tutorheading", get_string('settings_tutor', $component), ''));
    $settings->add(new admin_setting_configtextarea(
        "$component/systemprompt",
        get_string('settings_systemprompt', $component),
        get_string('settings_systemprompt_desc', $component),
        '',
        PARAM_RAW,
        80,
        8,
    ));
    $settings->add(new admin_setting_configtext("$component/maxturns",
        get_string('settings_maxturns', $component), get_string('settings_maxturns_desc', $component), 8, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/maxchars",
        get_string('settings_maxchars', $component), get_string('settings_maxchars_desc', $component), 40000, PARAM_INT));

    $settings->add(new admin_setting_heading("$component/limitsheading", get_string('settings_limits', $component), ''));
    $settings->add(new admin_setting_configtext("$component/userlimit",
        get_string('settings_userlimit', $component), get_string('settings_userlimit_desc', $component), 20, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/sitelimit",
        get_string('settings_sitelimit', $component), get_string('settings_sitelimit_desc', $component), 300, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/retentiondays",
        get_string('settings_retentiondays', $component), get_string('settings_retentiondays_desc', $component), 180, PARAM_INT));
}
