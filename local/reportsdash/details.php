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
 * The rows behind a widget, as a table to search, sort and page through ("View details").
 *
 * Takes the dashboard's filters (period, startdate, enddate, filtercourse) and cross-filter, like export.php.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\access;
use local_reportsdash\local\dataset;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\widget;

$widgetid = required_param('widgetid', PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$search = optional_param('q', '', PARAM_TEXT);
$sort = optional_param('sort', '', PARAM_TEXT);
$dir = optional_param('dir', 'asc', PARAM_ALPHA) === 'desc' ? 'desc' : 'asc';
$page = optional_param('page', 0, PARAM_INT);
$perpage = 25;

$widget = new widget($widgetid);
$dash = $widget->get_dashboard();
if ($dash->get_courseid()) {
    $courseid = $dash->get_courseid();
}
if ($courseid && $courseid != SITEID) {
    require_login(get_course($courseid));
    $PAGE->set_pagelayout('incourse');
} else {
    require_login();
    $PAGE->set_pagelayout('report');
}
$courseid = runner::resolve_courseid($dash, $courseid);
$context = runner::view_context($dash, $courseid);
access::require_view_dashboard($dash, $context);
// The same rows a download gives, so the same right.
require_capability('local/reportsdash:export', $context);
if ($widget->get('type') === 'text') {
    throw new moodle_exception('invalidsource', 'local_reportsdash');
}

// Filters as on the dashboard; they are kept in every link on this page.
$filterparams = [];
foreach (array_merge(['period', 'startdate', 'enddate', 'filtercourse'], runner::DRILL_FIELDS) as $name) {
    $value = optional_param($name, '', PARAM_RAW_TRIMMED);
    if ($value !== '' && $value !== '0') {
        $filterparams[$name] = $value;
    }
}
$filters = $filterparams;
if (
    !isset($filters['period']) && !isset($filters['startdate']) && !isset($filters['enddate'])
        && !empty($dash->get_json('filters')['daterange'])
) {
    // Opened without a period: the dashboard's default, as on the dashboard.
    $filters['period'] = $filterparams['period'] = $dash->get_default_period();
}
$baseparams = ['widgetid' => $widgetid] + ($courseid != SITEID && !$dash->get_courseid() ? ['courseid' => $courseid] : [])
    + $filterparams;
$url = new moodle_url('/local/reportsdash/details.php', $baseparams + array_filter(['q' => $search, 'sort' => $sort,
    'dir' => $sort ? $dir : '']));

$title = format_string($widget->get('title'), true, ['context' => $context]);
$dashname = format_string($dash->get('name'), true, ['context' => $context]);
$dashurl = new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]
    + ($courseid != SITEID && !$dash->get_courseid() ? ['courseid' => $courseid] : []) + $filterparams);

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title($title . ' | ' . $dashname);
$PAGE->set_heading($courseid != SITEID ? format_string(get_course($courseid)->fullname) : $dashname);
$PAGE->navbar->add(
    get_string('dashboards', 'local_reportsdash'),
    new moodle_url('/local/reportsdash/index.php', $courseid != SITEID ? ['courseid' => $courseid] : [])
);
$PAGE->navbar->add($dashname, $dashurl);
$PAGE->navbar->add($title);

$ds = runner::widget_dataset($widget, $courseid, $filters);
$total = count($ds->rows);
$ds = runner::search_rows($ds, $search);
if ($sort !== '') {
    $ds = runner::sort_rows($ds, $sort, $dir === 'desc');
}
$found = count($ds->rows);
$page = max(0, min($page, (int)floor(max(0, $found - 1) / $perpage)));
$rows = array_slice($ds->rows, $page * $perpage, $perpage);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

// What is shown: the period (or dates) and the cross-filter.
$scope = [];
if (!empty($filters['period']) && $filters['period'] !== 'custom' && in_array($filters['period'], runner::PERIODS, true)) {
    $scope[] = get_string('period_' . $filters['period'], 'local_reportsdash');
} else if (!empty($filters['startdate']) || !empty($filters['enddate'])) {
    $scope[] = s(($filters['startdate'] ?? '…') . ' – ' . ($filters['enddate'] ?? '…'));
}
if (isset($filters['drillcol'], $filters['drillval'])) {
    $scope[] = s($filters['drillcol'] . ': ' . $filters['drillval']);
}
$info = trim((string)($widget->get_json('config')['note'] ?? ''));
echo html_writer::start_div('d-flex flex-wrap align-items-center justify-content-between mb-3');
echo html_writer::div(
    html_writer::link($dashurl, $OUTPUT->pix_icon('i/previous', '') . get_string('backtodashboard', 'local_reportsdash', $dashname))
    . ($scope ? html_writer::span(' · ' . implode(' · ', $scope), 'text-muted') : ''),
    'mb-2'
);
echo html_writer::start_div('d-flex flex-wrap align-items-center');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => (new moodle_url('/local/reportsdash/details.php'))->out(false),
    'class' => 'form-inline d-flex mr-2 me-2 mb-2', 'role' => 'search']);
foreach ($baseparams + ($sort !== '' ? ['sort' => $sort, 'dir' => $dir] : []) as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
$searchlabel = get_string('searchrows', 'local_reportsdash');
echo html_writer::label($searchlabel, 'rd-details-q', false, ['class' => 'sr-only visually-hidden']);
echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q', 'id' => 'rd-details-q', 'value' => $search,
    'class' => 'form-control form-control-sm mr-1 me-1', 'placeholder' => get_string('searchrows', 'local_reportsdash')]);
echo html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']);
if ($search !== '') {
    echo html_writer::link(
        new moodle_url('/local/reportsdash/details.php', $baseparams),
        get_string('clear'),
        ['class' => 'btn btn-link btn-sm']
    );
}
echo html_writer::end_tag('form');
$download = new moodle_url('/local/reportsdash/export.php', ['widgetid' => $widgetid, 'courseid' => $courseid] + $filters);
echo html_writer::link(
    new moodle_url($download, ['format' => 'csv']),
    get_string('downloadcsv', 'local_reportsdash'),
    ['class' => 'btn btn-secondary btn-sm mr-2 me-2 mb-2']
);
echo html_writer::link(
    new moodle_url($download, ['format' => 'excel']),
    get_string('downloadexcel', 'local_reportsdash'),
    ['class' => 'btn btn-secondary btn-sm mb-2']
);
echo html_writer::end_div();
echo html_writer::end_div();
if ($info !== '') {
    echo html_writer::tag('p', s($info), ['class' => 'text-muted']);
}

if (!$ds->columns || !$total) {
    echo $OUTPUT->notification(get_string('nodata', 'local_reportsdash'), 'info', false);
} else if (!$found) {
    echo $OUTPUT->notification(get_string('nomatchingrows', 'local_reportsdash', s($search)), 'info', false);
} else {
    $a = (object)['from' => $page * $perpage + 1, 'to' => $page * $perpage + count($rows), 'total' => $found];
    echo html_writer::tag(
        'p',
        get_string('showingrows', 'local_reportsdash', $a)
        . ($found < $total ? ' ' . get_string('ofallrows', 'local_reportsdash', $total) : ''),
        ['class' => 'small text-muted mb-1', 'aria-live' => 'polite']
    );

    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm rd-details';
    $table->head = [];
    foreach ($ds->columns as $col) {
        $name = $col['name'];
        $sorted = $sort === $name;
        $next = $sorted && $dir === 'asc' ? 'desc' : 'asc';
        $link = html_writer::link(
            new moodle_url(
                '/local/reportsdash/details.php',
                $baseparams + array_filter(['q' => $search]) + ['sort' => $name, 'dir' => $next]
            ),
            s($name),
            ['title' => get_string('sortby') . ' ' . s($name)]
        );
        if ($sorted) {
            $link .= ' ' . $OUTPUT->pix_icon(
                $dir === 'asc' ? 't/sort_asc' : 't/sort_desc',
                get_string($dir === 'asc' ? 'asc' : 'desc')
            );
        }
        $cell = new html_table_cell($link);
        $cell->header = true;
        $cell->attributes['scope'] = 'col';
        if ($sorted) {
            $cell->attributes['aria-sort'] = $dir === 'asc' ? 'ascending' : 'descending';
        }
        if ($col['type'] === dataset::TYPE_INT || $col['type'] === dataset::TYPE_FLOAT) {
            $cell->attributes['class'] = 'text-right text-end';
        }
        $table->head[] = $cell;
    }
    foreach ($rows as $row) {
        $cells = [];
        foreach ($ds->columns as $col) {
            $value = $row[$col['name']] ?? '';
            if ($col['type'] === dataset::TYPE_TIMESTAMP && $value) {
                $value = userdate((int)$value, get_string('strftimedatetimeshort', 'core_langconfig'));
            } else if ($col['type'] === dataset::TYPE_FLOAT && is_numeric($value)) {
                $value = format_float((float)$value, -1);
            }
            $cell = new html_table_cell(s((string)$value));
            if ($col['type'] === dataset::TYPE_INT || $col['type'] === dataset::TYPE_FLOAT) {
                $cell->attributes['class'] = 'text-right text-end';
            }
            $cells[] = $cell;
        }
        $table->data[] = new html_table_row($cells);
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->paging_bar($found, $page, $perpage, $url);
    if ($ds->truncated) {
        echo $OUTPUT->notification(get_string('truncated', 'local_reportsdash', runner::max_rows()), 'warning', false);
    }
}

echo $OUTPUT->footer();
