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
 * Upgrade steps.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_aiplacement_sectionchat_upgrade(int $oldversion): bool {
    global $DB;
    if ($oldversion < 2026110700) {
        // The model is now always Claude Haiku 5.5, so its setting goes.
        unset_config('model', 'aiplacement_sectionchat');
        // Cheaper defaults. Only settings still at the old default change; an admin's own value stays.
        $cheaper = ['maxtokens' => [4096, 2048], 'maxturns' => [20, 8], 'maxchars' => [150000, 40000],
            'userlimit' => [40, 20], 'sitelimit' => [1000, 300]];
        foreach ($cheaper as $name => [$old, $new]) {
            if ((string) get_config('aiplacement_sectionchat', $name) === (string) $old) {
                set_config($name, $new, 'aiplacement_sectionchat');
            }
        }
        upgrade_plugin_savepoint(true, 2026110700, 'aiplacement', 'sectionchat');
    }
    if ($oldversion < 2026110702) {
        // Courses need an administrator's approval before the tutor can run in them, and can have their own style.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('aiplacement_sectionchat_course');
        $fields = [
            new xmldb_field('approved', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'quizzes'),
            new xmldb_field('timeapproved', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'approved'),
            new xmldb_field('teachingstyle', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timeapproved'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        // Approval is for new courses: courses already using the tutor stay approved.
        $DB->execute('UPDATE {aiplacement_sectionchat_course} SET approved = 1, timeapproved = ? WHERE enabled = 1', [time()]);
        upgrade_plugin_savepoint(true, 2026110702, 'aiplacement', 'sectionchat');
    }
    return true;
}
