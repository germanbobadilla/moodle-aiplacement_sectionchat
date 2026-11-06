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

if ($hassiteconfig) {
    $component = 'aiplacement_sectionchat';

    $settings->add(new admin_setting_heading("$component/apiheading", get_string('settings_api', $component), ''));
    $settings->add(new admin_setting_configpasswordunmask("$component/apikey",
        get_string('settings_apikey', $component), get_string('settings_apikey_desc', $component), ''));
    $settings->add(new admin_setting_configtext("$component/model",
        get_string('settings_model', $component), get_string('settings_model_desc', $component),
        claude_client::DEFAULT_MODEL, PARAM_TEXT));
    $settings->add(new admin_setting_configselect("$component/effort",
        get_string('settings_effort', $component), get_string('settings_effort_desc', $component),
        'low', ['low' => 'low', 'medium' => 'medium', 'high' => 'high']));
    $settings->add(new admin_setting_configtext("$component/maxtokens",
        get_string('settings_maxtokens', $component), get_string('settings_maxtokens_desc', $component), 4096, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/endpoint",
        get_string('settings_endpoint', $component), get_string('settings_endpoint_desc', $component),
        claude_client::DEFAULT_ENDPOINT, PARAM_URL));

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
        get_string('settings_maxturns', $component), get_string('settings_maxturns_desc', $component), 20, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/maxchars",
        get_string('settings_maxchars', $component), get_string('settings_maxchars_desc', $component), 150000, PARAM_INT));

    $settings->add(new admin_setting_heading("$component/limitsheading", get_string('settings_limits', $component), ''));
    $settings->add(new admin_setting_configtext("$component/userlimit",
        get_string('settings_userlimit', $component), get_string('settings_userlimit_desc', $component), 40, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/sitelimit",
        get_string('settings_sitelimit', $component), get_string('settings_sitelimit_desc', $component), 1000, PARAM_INT));
    $settings->add(new admin_setting_configtext("$component/retentiondays",
        get_string('settings_retentiondays', $component), get_string('settings_retentiondays_desc', $component), 180, PARAM_INT));
}
