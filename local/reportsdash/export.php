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
 * Download the rows behind a source or a widget, through Moodle's dataformat plugins.
 *
 * Filters are passed as f_<name> (f_starttime, f_endtime, f_courses, f_<custom>), or with the dashboard's
 * filter bar names (period, startdate, enddate as Y-m-d, filtercourse). A widget's download also follows the
 * dashboard's cross-filter (drillcol, drillval, drillfrom).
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
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

$sourceid = optional_param('sourceid', 0, PARAM_INT);
$widgetid = optional_param('widgetid', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$format = optional_param('format', 'csv', PARAM_ALPHA);

require_login();

if ($widgetid) {
    $widget = new widget($widgetid);
    $dash = $widget->get_dashboard();
    $courseid = runner::resolve_courseid($dash, $courseid);
    $context = runner::view_context($dash, $courseid);
    access::require_view_dashboard($dash, $context);
    require_capability('local/reportsdash:export', $context);
    if ($widget->get('type') === 'text') {
        throw new moodle_exception('invalidsource', 'local_reportsdash');
    }
    $record = new source($widget->get('sourceid'));
    $filename = $widget->get('title') ?: $record->get('name');
} else {
    $context = context_system::instance();
    $record = new source($sourceid);
    if (!access::can_view_source($record)) {
        require_capability('local/reportsdash:managesql', $context);
    }
    require_capability('local/reportsdash:export', $context);
    $courseid = SITEID;
    $filename = $record->get('name');
}

$raw = [];
foreach ($_GET as $name => $value) {
    if (strpos($name, 'f_') === 0 && !is_array($value)) {
        $raw[substr($name, 2)] = clean_param($value, PARAM_TEXT);
    }
}
// The dashboard's filter bar names, as on view.php.
foreach (array_merge(['period', 'startdate', 'enddate', 'filtercourse'], runner::DRILL_FIELDS) as $name) {
    $value = optional_param($name, '', PARAM_RAW_TRIMMED);
    if ($value !== '' && $value !== '0') {
        $raw[$name] = $value;
    }
}
if ($widgetid) {
    $ds = runner::widget_dataset($widget, $courseid, $raw);
} else {
    $raw = runner::normalise_filters($raw);
    $filters = runner::clean_filters($raw, source_impl::create($record));
    $ds = runner::get_dataset($record, runner::context_vars($courseid, $filters), $filters);
}

$columns = $ds->column_names();
$timestamps = [];
foreach ($ds->columns as $col) {
    if ($col['type'] === dataset::TYPE_TIMESTAMP) {
        $timestamps[] = $col['name'];
    }
}

\core\dataformat::download_data(
    clean_filename($filename),
    $format,
    $columns,
    new ArrayIterator($ds->rows),
    function ($row) use ($timestamps) {
        foreach ($timestamps as $name) {
            if (!empty($row[$name])) {
                $row[$name] = userdate($row[$name], get_string('strftimedatetimeshort', 'core_langconfig'));
            }
        }
        return $row;
    }
);
