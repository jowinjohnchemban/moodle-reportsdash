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
 * Add, edit or delete a widget.
 *
 * @package    local_reportsdash
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\widget_form;
use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

$id = optional_param('id', 0, PARAM_INT);
$dashid = optional_param('dashid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$widget = $id ? new widget($id) : null;
$dash = $widget ? $widget->get_dashboard() : new dashboard($dashid);
$context = $dash->get_context();
$courseid = $dash->get_courseid();
if ($courseid) {
    require_login(get_course($courseid));
} else {
    require_login();
}
if (!access::can_edit_dashboard($dash)) {
    require_capability('local/reportsdash:managedashboards', $context);
}

$url = new moodle_url('/local/reportsdash/edit_widget.php', $id ? ['id' => $id] : ['dashid' => $dash->get('id')]);
$viewurl = new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'admin');
$title = $widget ? get_string('editwidget', 'local_reportsdash') : get_string('addwidget', 'local_reportsdash');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($dash->get('name'), true, ['context' => $context]));

if ($widget && $action === 'delete') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $widget->delete();
        redirect($viewurl, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(get_string('confirmdeletewidget', 'local_reportsdash', format_string($widget->get('title'))),
        new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]), $viewurl);
    echo $OUTPUT->footer();
    die();
}

// Sources this editor may use. Keep the widget's current one even if it is no longer shared.
$sources = [];
foreach (source::get_records([], 'name') as $src) {
    if (access::can_use_source($src) || ($widget && (int)$widget->get('sourceid') === (int)$src->get('id'))) {
        $sources[$src->get('id')] = format_string($src->get('name'));
    }
}

// Column names of the saved source, from a small sample run.
$columns = [];
$columnsource = $widget ? (int)$widget->get('sourceid') : 0;
if ($columnsource) {
    try {
        $sample = runner::get_dataset(new source($columnsource), runner::context_vars($courseid ?: SITEID), [], 50);
        $columns = $sample->column_names();
    } catch (moodle_exception $e) {
        $columns = [];
    }
}

$form = new widget_form($url, ['sources' => $sources, 'columns' => $columns, 'columnsource' => $columnsource]);

if ($widget) {
    $config = $widget->get_json('config');
    $t = $config['transform'] ?? [];
    $kpi = $config['kpi'] ?? [];
    $pos = $dash->get_widget_position((int)$widget->get('id')) ?: ['w' => 6, 'h' => 4];
    $form->set_data([
        'id' => $widget->get('id'),
        'dashid' => $dash->get('id'),
        'title' => $widget->get('title'),
        'type' => $widget->get('type'),
        'sourceid' => $widget->get('sourceid'),
        'charttype' => $config['charttype'] ?? 'bar',
        'showlegend' => !isset($config['showlegend']) || $config['showlegend'],
        'dimension' => $t['dimension'] ?? '',
        'bucket' => $t['bucket'] ?? 'none',
        'series' => widget_form::format_series($t['series'] ?? []),
        'splitby' => $t['splitby'] ?? '',
        'sort' => $t['sort'] ?? 'none',
        'limit' => $t['limit'] ?? 0,
        'other' => !empty($t['other']),
        'kpicolumn' => $kpi['column'] ?? '',
        'kpiagg' => $kpi['agg'] ?? 'none',
        'kpiformat' => $kpi['format'] ?? 'number',
        'kpidecimals' => $kpi['decimals'] ?? 0,
        'kpisuffix' => $kpi['suffix'] ?? '',
        'kpicompare' => !empty($kpi['compare']),
        'text_editor' => ['text' => $config['text'] ?? '', 'format' => $config['textformat'] ?? FORMAT_HTML],
        'w' => $pos['w'],
        'h' => $pos['h'],
    ]);
} else {
    $form->set_data(['dashid' => $dash->get('id')]);
}

if ($form->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $form->get_data()) {
    if ($data->type !== 'text') {
        $src = new source($data->sourceid);
        $unchanged = $widget && (int)$widget->get('sourceid') === (int)$data->sourceid;
        if (!$unchanged && !access::can_use_source($src)) {
            throw new moodle_exception('invalidsource', 'local_reportsdash');
        }
    }
    $config = [
        'charttype' => $data->charttype,
        'showlegend' => !empty($data->showlegend),
        'transform' => [
            'dimension' => (string)$data->dimension,
            'bucket' => $data->bucket,
            'series' => widget_form::parse_series((string)$data->series),
            'splitby' => (string)$data->splitby,
            'sort' => $data->sort,
            'limit' => max(0, (int)$data->limit),
            'other' => !empty($data->other),
        ],
        'kpi' => [
            'column' => (string)$data->kpicolumn,
            'agg' => $data->kpiagg,
            'format' => $data->kpiformat,
            'decimals' => max(0, min(6, (int)$data->kpidecimals)),
            'suffix' => (string)$data->kpisuffix,
            'compare' => !empty($data->kpicompare),
        ],
        'text' => $data->text_editor['text'],
        'textformat' => $data->text_editor['format'],
    ];

    $transaction = $DB->start_delegated_transaction();
    $widget = $widget ?: new widget(0, (object)['dashid' => $dash->get('id')]);
    $widget->set('title', $data->title);
    $widget->set('type', $data->type);
    $widget->set('sourceid', $data->type === 'text' ? 0 : (int)$data->sourceid);
    $widget->set_json('config', $config);
    $widget->save();

    $pos = $dash->get_widget_position((int)$widget->get('id'));
    if ($pos === null) {
        // New widget: place it below everything else.
        $bottom = 0;
        foreach ($dash->get_json('layout') as $item) {
            $c = dashboard::clamp($item);
            $bottom = max($bottom, $c['y'] + $c['h']);
        }
        $pos = ['x' => 0, 'y' => $bottom];
    }
    $pos['w'] = (int)$data->w;
    $pos['h'] = (int)$data->h;
    $dash->set_widget_position((int)$widget->get('id'), $pos);
    $dash->update();
    $transaction->allow_commit();

    redirect($viewurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if (!$sources) {
    echo $OUTPUT->notification(get_string('nosourcesavailable', 'local_reportsdash'), 'warning');
}
$form->display();
echo $OUTPUT->footer();
