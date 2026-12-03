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
 * A source's own page: its rows as a table, with filters and export.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\access;
use local_reportsdash\local\dataset;
use local_reportsdash\local\runner;
use local_reportsdash\local\source\base as source_impl;
use local_reportsdash\output\dashboard as dashboard_output;
use local_reportsdash\persistent\source;

$id = required_param('id', PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

require_login();
$context = context_system::instance();
$record = new source($id);
if (!access::can_view_source($record)) {
    require_capability('local/reportsdash:managesql', $context);
}
$impl = source_impl::create($record);
$used = $impl->get_used_filters();

// Filters: dates and course from the shared helper, other %%FILTER_X%% names as f_x text fields.
$requestfilters = dashboard_output::filters_from_request();
$custom = [];
foreach ($used as $name) {
    if (!in_array($name, ['DATERANGE', 'STARTTIME', 'ENDTIME', 'COURSES'], true)) {
        $custom[$name] = optional_param('f_' . strtolower($name), '', PARAM_TEXT);
    }
}
$urlparams = ['id' => $id];
foreach (['startdate', 'enddate', 'filtercourse'] as $p) {
    $v = optional_param($p, '', PARAM_RAW_TRIMMED);
    if ($v !== '' && $v !== '0') {
        $urlparams[$p] = $v;
    }
}
foreach ($custom as $name => $value) {
    if ($value !== '') {
        $urlparams['f_' . strtolower($name)] = $value;
    }
}

$url = new moodle_url('/local/reportsdash/source.php', $urlparams);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(format_string($record->get('name')));
$PAGE->set_heading(get_string('pluginname', 'local_reportsdash'));
$PAGE->navbar->add(get_string('sources', 'local_reportsdash'), new moodle_url('/local/reportsdash/index.php'));
$PAGE->navbar->add(format_string($record->get('name')));

$raw = $custom;
foreach ($requestfilters as $k => $v) {
    $raw[$k] = $v;
}

$error = null;
$ds = null;
try {
    $filters = runner::clean_filters($raw, $impl);
    $ds = runner::get_dataset($record, runner::context_vars(SITEID, $filters), $filters);
} catch (moodle_exception $e) {
    $error = $e->getMessage() . (access::can_manage_source($record) && !empty($e->debuginfo) ? ' — ' . s($e->debuginfo) : '');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($record->get('name')));
if ($record->get('description')) {
    echo html_writer::div(format_text($record->get('description'), FORMAT_PLAIN), 'text-muted mb-3');
}
if (access::can_manage_source($record)) {
    echo html_writer::div(html_writer::link(
        new moodle_url('/local/reportsdash/edit_source.php', ['id' => $id]),
        get_string('editsource', 'local_reportsdash'),
        ['class' => 'btn btn-secondary btn-sm']
    ), 'mb-3');
}

// Filter form.
$hasdate = in_array('DATERANGE', $used, true) || in_array('STARTTIME', $used, true) || in_array('ENDTIME', $used, true);
if ($hasdate || in_array('COURSES', $used, true) || $custom) {
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(),
        'class' => 'form-inline d-flex flex-wrap align-items-end mb-3']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    $field = function ($label, $input) {
        return html_writer::tag('label', $label . ' ' . $input, ['class' => 'mr-2 me-2 mb-1']);
    };
    if ($hasdate) {
        foreach (
            ['startdate' => get_string('filterfrom', 'local_reportsdash'),
            'enddate' => get_string('filterto', 'local_reportsdash')] as $name => $label
        ) {
            echo $field($label, html_writer::empty_tag('input', ['type' => 'date', 'name' => $name,
                'class' => 'form-control form-control-sm', 'value' => $urlparams[$name] ?? '']));
        }
    }
    if (in_array('COURSES', $used, true)) {
        echo $field(get_string('course'), html_writer::select(
            dashboard_output::course_options(),
            'filtercourse',
            $requestfilters['courses'] ?? 0,
            [0 => get_string('all')],
            ['class' => 'custom-select custom-select-sm form-select-sm']
        ));
    }
    foreach ($custom as $name => $value) {
        echo $field(s(ucfirst(strtolower($name))), html_writer::empty_tag('input', ['type' => 'text',
            'name' => 'f_' . strtolower($name), 'value' => $value, 'class' => 'form-control form-control-sm']));
    }
    echo html_writer::tag('button', get_string('apply', 'local_reportsdash'), ['type' => 'submit',
        'class' => 'btn btn-primary btn-sm mb-1']);
    echo html_writer::end_tag('form');
}

if ($error !== null) {
    echo $OUTPUT->notification($error, 'error');
} else if (!$ds->rows) {
    echo $OUTPUT->notification(get_string('norows', 'local_reportsdash'), 'info');
} else {
    // Export buttons.
    if (has_capability('local/reportsdash:export', $context)) {
        $exportparams = ['sourceid' => $id];
        foreach ($raw as $k => $v) {
            $exportparams['f_' . strtolower($k)] = $v;
        }
        $buttons = [];
        foreach (['csv', 'excel', 'ods', 'json'] as $format) {
            $buttons[] = html_writer::link(
                new moodle_url('/local/reportsdash/export.php', $exportparams + ['format' => $format]),
                get_string('dataformat', 'dataformat_' . $format),
                ['class' => 'btn btn-secondary btn-sm mr-1 me-1']
            );
        }
        echo html_writer::div(get_string('download') . ': ' . implode('', $buttons), 'mb-2');
    }
    if ($ds->truncated) {
        echo $OUTPUT->notification(get_string('truncated', 'local_reportsdash', runner::max_rows()), 'warning');
    }

    $total = count($ds->rows);
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = array_map('s', $ds->column_names());
    foreach (array_slice($ds->rows, $page * $perpage, $perpage) as $row) {
        $cells = [];
        foreach ($ds->columns as $col) {
            $v = $row[$col['name']];
            if ($col['type'] === dataset::TYPE_TIMESTAMP && $v) {
                $cells[] = userdate($v, get_string('strftimedatetimeshort', 'core_langconfig'));
            } else {
                $cells[] = s((string)$v);
            }
        }
        $table->data[] = $cells;
    }
    echo html_writer::div(get_string('rowcount', 'local_reportsdash', $total), 'text-muted small mb-1');
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
}

echo $OUTPUT->footer();
