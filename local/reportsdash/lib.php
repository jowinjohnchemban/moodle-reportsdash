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
 * Navigation callbacks.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Dashboards" to the course's Reports menu for people who can make course dashboards or
 * view one there (such as the course overview, offered in every course).
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_reportsdash_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context) {
    $access = \local_reportsdash\local\access::class;
    if (!$access::can_create_dashboard($context) && !$access::dashboards_for($context)) {
        return;
    }
    $url = new moodle_url('/local/reportsdash/index.php', ['courseid' => $course->id]);
    $navigation->add(
        get_string('dashboards', 'local_reportsdash'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_reportsdash',
        new pix_icon('i/report', '')
    );
}

/**
 * Add "Dashboards" to the Reports section of the user's own profile, when site dashboards
 * (such as "My learning") are shared with them.
 *
 * @param \core_user\output\myprofile\tree $tree
 * @param stdClass $user
 * @param bool $iscurrentuser
 * @param stdClass|null $course
 */
function local_reportsdash_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if (
        !$iscurrentuser || !isloggedin() || isguestuser()
            || !\local_reportsdash\local\access::dashboards_for(context_system::instance())
    ) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'reports',
        'local_reportsdash',
        get_string('dashboards', 'local_reportsdash'),
        null,
        new moodle_url('/local/reportsdash/index.php')
    ));
}
