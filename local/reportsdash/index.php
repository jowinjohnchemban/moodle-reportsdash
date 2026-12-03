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
 * List dashboards (site or one course) and, at site level, data sources.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\access;
use local_reportsdash\local\source\reportbuilder;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;

$courseid = optional_param('courseid', 0, PARAM_INT);

if ($courseid && $courseid != SITEID) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($courseid);
    $PAGE->set_pagelayout('incourse');
} else {
    $courseid = 0;
    require_login();
    $context = context_system::instance();
    $PAGE->set_pagelayout('admin');
}
$url = new moodle_url('/local/reportsdash/index.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('dashboards', 'local_reportsdash'));
$PAGE->set_heading($courseid ? format_string($course->fullname) : get_string('pluginname', 'local_reportsdash'));

$cancreate = access::can_create_dashboard($context);
$canmanagesql = !$courseid && access::can_manage_source();
$canmanagesources = !$courseid && has_capability('local/reportsdash:managesources', context_system::instance());
$canmanagerb = $canmanagesources && reportbuilder::available();
$viewall = has_capability('local/reportsdash:viewall', context_system::instance());

$dashboards = access::dashboards_for($context);
$viewurl = function (dashboard $dash) use ($courseid): moodle_url {
    return new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')] +
        ($courseid && $dash->is_in_courses() ? ['courseid' => $courseid] : []));
};
// Nothing to choose from: go straight to the one dashboard.
if (count($dashboards) === 1 && !$cancreate && !$canmanagesql && !$canmanagesources) {
    redirect($viewurl(reset($dashboards)));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboards', 'local_reportsdash'));

if ($cancreate) {
    $newurl = new moodle_url('/local/reportsdash/edit_dashboard.php', $courseid ? ['courseid' => $courseid] : []);
    echo html_writer::start_div('d-flex flex-wrap');
    echo $OUTPUT->single_button($newurl, get_string('newdashboard', 'local_reportsdash'), 'get', ['class' => 'mr-2 me-2']);
    echo $OUTPUT->single_button(
        new moodle_url('/local/reportsdash/import.php', $courseid ? ['courseid' => $courseid] : []),
        get_string('newfromtemplate', 'local_reportsdash'),
        'get'
    );
    echo html_writer::end_div();
}

if ($dashboards) {
    $table = new html_table();
    $table->head = [get_string('name'), get_string('widgets', 'local_reportsdash'), get_string('visible'),
        get_string('lastmodified'), get_string('actions')];
    foreach ($dashboards as $dash) {
        $actions = [];
        if (access::can_edit_dashboard($dash)) {
            $actions[] = $OUTPUT->action_icon(new moodle_url(
                '/local/reportsdash/edit_dashboard.php',
                ['id' => $dash->get('id')]
            ), new pix_icon('t/edit', get_string('edit')));
            $actions[] = $OUTPUT->action_icon(new moodle_url(
                '/local/reportsdash/schedules.php',
                ['dashid' => $dash->get('id')]
            ), new pix_icon('i/scheduled', get_string('schedules', 'local_reportsdash')));
            $actions[] = $OUTPUT->action_icon(
                new moodle_url(
                    '/local/reportsdash/export_dashboard.php',
                    ['id' => $dash->get('id'), 'sesskey' => sesskey()]
                ),
                new pix_icon('t/download', get_string('exportjson', 'local_reportsdash'))
            );
            $actions[] = $OUTPUT->action_icon(new moodle_url(
                '/local/reportsdash/edit_dashboard.php',
                ['id' => $dash->get('id'), 'action' => 'delete']
            ), new pix_icon('t/delete', get_string('delete')));
        }
        $name = html_writer::link($viewurl($dash), format_string($dash->get('name'), true, ['context' => $context]));
        if ($dash->is_in_courses() && !$courseid) {
            $name .= ' ' . html_writer::span(get_string('incourses', 'local_reportsdash'), 'badge badge-info bg-info text-white');
        }
        $table->data[] = [
            $name,
            \local_reportsdash\persistent\widget::count_records(['dashid' => $dash->get('id')]),
            $dash->get('visible') ? get_string('yes') : get_string('no'),
            userdate($dash->get('timemodified'), get_string('strftimedatetimeshort', 'core_langconfig')),
            implode(' ', $actions),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('nodashboards', 'local_reportsdash'), 'info');
}

if ($canmanagesql || $canmanagesources || ($viewall && !$courseid)) {
    echo $OUTPUT->heading(get_string('sources', 'local_reportsdash'), 3, 'mt-4');
    echo html_writer::start_div('d-flex flex-wrap');
    if ($canmanagesql) {
        echo $OUTPUT->single_button(
            new moodle_url('/local/reportsdash/edit_source.php', ['type' => 'sql']),
            get_string('newsource', 'local_reportsdash'),
            'get',
            ['class' => 'mr-2 me-2']
        );
    }
    if ($canmanagesources) {
        echo $OUTPUT->single_button(
            new moodle_url('/local/reportsdash/edit_source.php', ['type' => 'builtin']),
            get_string('newbuiltinsource', 'local_reportsdash'),
            'get',
            ['class' => 'mr-2 me-2']
        );
    }
    if ($canmanagerb) {
        echo $OUTPUT->single_button(
            new moodle_url('/local/reportsdash/edit_source.php', ['type' => 'reportbuilder']),
            get_string('newrbsource', 'local_reportsdash'),
            'get'
        );
    }
    echo html_writer::end_div();
    $sources = source::get_records([], 'name');
    if ($sources) {
        $table = new html_table();
        $table->head = [get_string('name'), get_string('type', 'local_reportsdash'), get_string('shared', 'local_reportsdash'),
            get_string('lastmodified'), get_string('actions')];
        foreach ($sources as $src) {
            $actions = [];
            if (access::can_manage_source($src)) {
                $actions[] = $OUTPUT->action_icon(new moodle_url(
                    '/local/reportsdash/edit_source.php',
                    ['id' => $src->get('id')]
                ), new pix_icon('t/edit', get_string('edit')));
                $actions[] = $OUTPUT->action_icon(new moodle_url(
                    '/local/reportsdash/edit_source.php',
                    ['id' => $src->get('id'), 'action' => 'delete']
                ), new pix_icon('t/delete', get_string('delete')));
            }
            $table->data[] = [
                html_writer::link(
                    new moodle_url('/local/reportsdash/source.php', ['id' => $src->get('id')]),
                    format_string($src->get('name'))
                ),
                get_string('sourcetype_' . $src->get('type'), 'local_reportsdash'),
                $src->get('shared') ? get_string('yes') : get_string('no'),
                userdate($src->get('timemodified'), get_string('strftimedatetimeshort', 'core_langconfig')),
                implode(' ', $actions),
            ];
        }
        echo html_writer::table($table);
    } else {
        echo $OUTPUT->notification(get_string('nosources', 'local_reportsdash'), 'info');
    }
}

echo $OUTPUT->footer();
