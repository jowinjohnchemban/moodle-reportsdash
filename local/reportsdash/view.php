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
 * View a dashboard full-page.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\output\dashboard as dashboard_output;
use local_reportsdash\persistent\dashboard;

$id = required_param('id', PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);

$dash = new dashboard($id);
if ($dash->get_courseid()) {
    $courseid = $dash->get_courseid();
}
if ($courseid && $courseid != SITEID) {
    $course = get_course($courseid);
    require_login($course);
    $PAGE->set_pagelayout('incourse');
} else {
    require_login();
    $PAGE->set_pagelayout('report');
}
$courseid = runner::resolve_courseid($dash, $courseid);
$context = runner::view_context($dash, $courseid);

// Not in the audience: say so plainly, without the dashboard's name, and offer a way back.
if (!access::can_view_dashboard($dash, $context)) {
    $PAGE->set_url(new moodle_url('/local/reportsdash/view.php', ['id' => $id]));
    $PAGE->set_context($context);
    $PAGE->set_title(get_string('dashboards', 'local_reportsdash'));
    $PAGE->set_heading($courseid != SITEID ? format_string(get_course($courseid)->fullname) : $SITE->fullname);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('dashnotshared', 'local_reportsdash'), 'info', false);
    echo $OUTPUT->continue_button($courseid != SITEID ? new moodle_url('/course/view.php', ['id' => $courseid])
        : new moodle_url('/my/'));
    echo $OUTPUT->footer();
    exit;
}

$urlparams = ['id' => $id];
if (!$dash->get_courseid() && $courseid != SITEID) {
    $urlparams['courseid'] = $courseid;
}
foreach (['period', 'startdate', 'enddate', 'filtercourse'] as $p) {
    $v = optional_param($p, '', PARAM_RAW_TRIMMED);
    if ($v !== '' && $v !== '0') {
        $urlparams[$p] = $v;
    }
}
$url = new moodle_url('/local/reportsdash/view.php', $urlparams);
$PAGE->set_url($url);
$PAGE->set_context($context);
$name = format_string($dash->get('name'), true, ['context' => $context]);
$PAGE->set_title($name);
$PAGE->set_heading($courseid != SITEID ? format_string(get_course($courseid)->fullname) : $name);
$PAGE->navbar->add(
    get_string('dashboards', 'local_reportsdash'),
    new moodle_url('/local/reportsdash/index.php', $dash->get_courseid() ? ['courseid' => $courseid] : [])
);
$PAGE->navbar->add($name);

$filters = dashboard_output::filters_from_request($dash);
$renderable = new dashboard_output($dash, $courseid, $filters, $url);

echo $OUTPUT->header();
if ($courseid != SITEID) {
    // In a course the page heading is the course name; on the site it is already the dashboard's name.
    echo $OUTPUT->heading($name);
}
echo $OUTPUT->render_from_template('local_reportsdash/dashboard', $renderable->export_for_template($OUTPUT));
echo $OUTPUT->footer();
