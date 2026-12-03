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
 * Admin settings and the link under Site administration > Reports.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('reports', new admin_externalpage(
    'local_reportsdash_index',
    get_string('pluginname', 'local_reportsdash'),
    new moodle_url('/local/reportsdash/index.php'),
    ['local/reportsdash:managedashboards', 'local/reportsdash:managesql', 'local/reportsdash:viewall']
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_reportsdash', get_string('pluginsettings', 'local_reportsdash'));
    $ADMIN->add('localplugins', $settings);

    $settings->add(new admin_setting_configtext(
        'local_reportsdash/maxrows',
        get_string('maxrows', 'local_reportsdash'),
        get_string('maxrows_desc', 'local_reportsdash'),
        5000,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configduration(
        'local_reportsdash/querytimelimit',
        get_string('querytimelimit', 'local_reportsdash'),
        get_string('querytimelimit_desc', 'local_reportsdash'),
        60
    ));

    $settings->add(new admin_setting_heading(
        'local_reportsdash/statsheading',
        get_string('statsheading', 'local_reportsdash'),
        get_string('statsheading_desc', 'local_reportsdash')
    ));
    $settings->add(new admin_setting_configtext(
        'local_reportsdash/statsbackfill',
        get_string('statsbackfill', 'local_reportsdash'),
        get_string('statsbackfill_desc', 'local_reportsdash'),
        30,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configduration(
        'local_reportsdash/statssessiontimeout',
        get_string('statssessiontimeout', 'local_reportsdash'),
        get_string('statssessiontimeout_desc', 'local_reportsdash'),
        1800,
        MINSECS
    ));
}
