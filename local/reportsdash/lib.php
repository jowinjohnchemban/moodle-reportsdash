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
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Dashboards" to the course's Reports menu for people who can make course dashboards.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_reportsdash_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context) {
    if (!\local_reportsdash\local\access::can_create_dashboard($context)) {
        return;
    }
    $url = new moodle_url('/local/reportsdash/index.php', ['courseid' => $course->id]);
    $navigation->add(get_string('dashboards', 'local_reportsdash'), $url, navigation_node::TYPE_SETTING,
        null, 'local_reportsdash', new pix_icon('i/report', ''));
}
