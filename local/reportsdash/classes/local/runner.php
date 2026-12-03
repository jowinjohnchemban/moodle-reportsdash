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

namespace local_reportsdash\local;

use local_reportsdash\local\source\base as source_impl;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Runs sources and widgets: context variables, filter checks, caching, transforms.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class runner {
    /** Rows sent to a table widget. */
    const TABLE_MAX_ROWS = 500;

    /** Cross-filter parameters: the column, the value picked, and the widget it was picked in. */
    const DRILL_FIELDS = ['drillcol', 'drillval', 'drillfrom'];

    /** Column types a value can be picked from for cross-filtering. */
    const DRILL_TYPES = [dataset::TYPE_TEXT, dataset::TYPE_INT];

    /**
     * Course the dashboard runs in: the dashboard's own course, else the page's course, else the site.
     *
     * @param dashboard|null $dash
     * @param int $courseid Course of the page, 0 for none.
     * @return int
     */
    public static function resolve_courseid(?dashboard $dash, int $courseid): int {
        if ($dash && $dash->get_courseid()) {
            return $dash->get_courseid();
        }
        if ($courseid && $courseid != SITEID) {
            if (!access::can_use_course($courseid)) {
                throw new \required_capability_exception(
                    \context_course::instance($courseid),
                    'moodle/course:view',
                    'nopermissions',
                    ''
                );
            }
            return $courseid;
        }
        return SITEID;
    }

    /**
     * Context in which a dashboard is being viewed.
     *
     * @param dashboard $dash
     * @param int $courseid Resolved course id.
     * @return \context
     */
    public static function view_context(dashboard $dash, int $courseid): \context {
        if ($courseid && $courseid != SITEID) {
            return \context_course::instance($courseid);
        }
        return $dash->get_context();
    }

    /**
     * Values for %%COURSEID%%, %%USERID%% and the others.
     *
     * @param int $courseid Resolved course id.
     * @param array $filters Clean filters (STARTTIME/ENDTIME override the defaults).
     * @return array
     */
    public static function context_vars(int $courseid, array $filters = []): array {
        global $USER, $CFG, $DB;
        $now = time();
        return [
            'courseid' => $courseid,
            'userid' => (int)$USER->id,
            'categoryid' => $courseid && $courseid != SITEID ? (int)$DB->get_field('course', 'category', ['id' => $courseid]) : 0,
            'siteid' => SITEID,
            'starttime' => isset($filters['STARTTIME']) ? (int)$filters['STARTTIME'] : 0,
            'endtime' => isset($filters['ENDTIME']) ? (int)$filters['ENDTIME'] : $now,
            'now' => $now,
            'wwwroot' => $CFG->wwwroot,
        ];
    }

    /**
     * A Y-m-d date in the user's timezone as a timestamp: start of the day, or its last second.
     *
     * @param string $value
     * @param bool $endofday
     * @return int 0 when not a date.
     */
    public static function parse_date(string $value, bool $endofday = false): int {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return 0;
        }
        return $endofday ? make_timestamp((int)$m[1], (int)$m[2], (int)$m[3], 23, 59, 59)
            : make_timestamp((int)$m[1], (int)$m[2], (int)$m[3], 0, 0, 0);
    }

    /** Periods offered in the filter bar; custom uses the start and end dates. */
    const PERIODS = ['7d', '30d', '90d', 'year', 'all', 'custom'];

    /** Period a dashboard opens with unless its settings say otherwise. */
    const DEFAULT_PERIOD = '30d';

    /**
     * Start and end of a period, in the user's timezone, up to now.
     *
     * @param string $period One of PERIODS.
     * @param int $now
     * @return array|null [starttime, endtime], or null for all, custom or an unknown period.
     */
    public static function period_range(string $period, int $now = 0): ?array {
        $now = $now ?: time();
        // Whole days, ending with today, so the range (and the cache key) stays the same all day.
        $end = usergetmidnight($now) + DAYSECS - 1;
        $days = ['7d' => 7, '30d' => 30, '90d' => 90][$period] ?? null;
        if ($days) {
            return [usergetmidnight($now - ($days - 1) * DAYSECS), $end];
        }
        if ($period === 'year') {
            return [make_timestamp((int)userdate($now, '%Y', 99, false), 1, 1, 0, 0, 0), $end];
        }
        return null;
    }

    /**
     * Accept the filter bar's own names (period, startdate and enddate as Y-m-d, filtercourse) next to
     * starttime, endtime and courses, so the page URL and the data requests use the same values.
     *
     * @param array $raw
     * @return array
     */
    public static function normalise_filters(array $raw): array {
        $out = [];
        $period = isset($raw['period']) && is_scalar($raw['period']) ? (string)$raw['period'] : '';
        unset($raw['period']);
        foreach ($raw as $name => $value) {
            $lower = strtolower((string)$name);
            if (($lower === 'startdate' || $lower === 'enddate') && is_scalar($value)) {
                $time = self::parse_date((string)$value, $lower === 'enddate');
                if ($time) {
                    $out[$lower === 'startdate' ? 'starttime' : 'endtime'] = $time;
                }
            } else if ($lower === 'filtercourse') {
                $out['courses'] = is_scalar($value) ? (int)$value : 0;
            } else {
                $out[$name] = $value;
            }
        }
        // A named period wins over dates; "all" means no dates.
        if ($range = self::period_range($period)) {
            [$out['starttime'], $out['endtime']] = $range;
        } else if ($period === 'all') {
            unset($out['starttime'], $out['endtime']);
        }
        return $out;
    }

    /**
     * The cross-filter in a request, if any.
     *
     * @param array $raw
     * @return array|null ['column' => string, 'value' => string, 'from' => int]
     */
    public static function drill_of(array $raw): ?array {
        $column = isset($raw['drillcol']) && is_scalar($raw['drillcol']) ? trim(clean_param($raw['drillcol'], PARAM_TEXT)) : '';
        if ($column === '' || !isset($raw['drillval']) || !is_scalar($raw['drillval'])) {
            return null;
        }
        return [
            'column' => $column,
            'value' => clean_param((string)$raw['drillval'], PARAM_TEXT),
            'from' => (int)($raw['drillfrom'] ?? 0),
        ];
    }

    /**
     * Keep the rows whose column has the picked value. Widgets whose source has no such column, and
     * the widget the value was picked in, are left as they are.
     *
     * @param dataset $ds
     * @param array|null $drill From drill_of().
     * @param int $widgetid
     * @return dataset
     */
    public static function apply_drill(dataset $ds, ?array $drill, int $widgetid): dataset {
        if (!$drill || $drill['from'] === $widgetid || $ds->type_of($drill['column']) === null) {
            return $ds;
        }
        $column = $drill['column'];
        $copy = clone $ds;
        $copy->rows = array_values(array_filter($ds->rows, function ($row) use ($column, $drill) {
            return isset($row[$column]) && (string)$row[$column] === $drill['value'];
        }));
        return $copy;
    }

    /**
     * The rows behind a widget, with the filters of a request (filter bar names or f_<name>) and its
     * cross-filter. Access is the caller's to check.
     *
     * @param widget $widget
     * @param int $courseid Resolved course id (SITEID on the site).
     * @param array $raw Filters as in the request, before normalise_filters().
     * @return dataset
     */
    public static function widget_dataset(widget $widget, int $courseid, array $raw): dataset {
        $record = new source($widget->get('sourceid'));
        $normal = self::normalise_filters($raw);
        $filters = self::clean_filters($normal, source_impl::create($record));
        $ds = self::get_dataset($record, self::context_vars($courseid, $filters), $filters);
        return self::apply_drill($ds, self::drill_of($normal), (int)$widget->get('id'));
    }

    /**
     * Rows whose cells contain the text, ignoring case. Timestamps match as the user sees them.
     *
     * @param dataset $ds
     * @param string $search
     * @return dataset
     */
    public static function search_rows(dataset $ds, string $search): dataset {
        $search = \core_text::strtolower(trim($search));
        if ($search === '') {
            return $ds;
        }
        $copy = clone $ds;
        $copy->rows = array_values(array_filter($ds->rows, function ($row) use ($ds, $search) {
            foreach ($ds->columns as $col) {
                $value = $row[$col['name']] ?? '';
                if ($col['type'] === dataset::TYPE_TIMESTAMP && $value) {
                    $value = userdate((int)$value, get_string('strftimedatetimeshort', 'core_langconfig'));
                }
                if (\core_text::strpos(\core_text::strtolower((string)$value), $search) !== false) {
                    return true;
                }
            }
            return false;
        }));
        return $copy;
    }

    /**
     * Rows sorted by one column: numbers and times by value, text in natural order; empty cells last.
     *
     * @param dataset $ds
     * @param string $column
     * @param bool $desc
     * @return dataset
     */
    public static function sort_rows(dataset $ds, string $column, bool $desc = false): dataset {
        $type = $ds->type_of($column);
        if ($type === null) {
            return $ds;
        }
        $numeric = $type !== dataset::TYPE_TEXT;
        $copy = clone $ds;
        usort($copy->rows, function ($a, $b) use ($column, $numeric, $desc) {
            $x = $a[$column] ?? null;
            $y = $b[$column] ?? null;
            if ($x === null || $x === '' || $y === null || $y === '') {
                return ($x === null || $x === '') <=> ($y === null || $y === '');
            }
            $cmp = $numeric ? ((float)$x <=> (float)$y) : strnatcasecmp((string)$x, (string)$y);
            return $desc ? -$cmp : $cmp;
        });
        return $copy;
    }

    /**
     * Keep only filters the source uses, with clean values. A chosen course must be one the user can see.
     *
     * @param array $raw Name => value from the request (names case-insensitive).
     * @param source_impl $impl
     * @return array Upper-case name => clean value.
     */
    public static function clean_filters(array $raw, source_impl $impl): array {
        $used = $impl->get_used_filters();
        $clean = [];
        foreach ($raw as $name => $value) {
            $name = strtoupper((string)$name);
            if ($value === null || $value === '' || $value === 0 || $value === '0') {
                continue;
            }
            if ($name === 'STARTTIME' || $name === 'ENDTIME') {
                if (in_array('DATERANGE', $used, true) || in_array($name, $used, true)) {
                    $clean[$name] = clean_param($value, PARAM_INT);
                }
                continue;
            }
            if (!in_array($name, $used, true)) {
                continue;
            }
            if (in_array($name, ['COURSES', 'CATEGORIES', 'USERS', 'COHORTS'], true)) {
                $value = clean_param($value, PARAM_INT);
                if ($name === 'COURSES' && !access::can_use_course($value)) {
                    throw new \moodle_exception('invalidcoursefilter', 'local_reportsdash');
                }
                $clean[$name] = $value;
            } else {
                $clean[$name] = clean_param(is_array($value) ? reset($value) : $value, PARAM_TEXT);
            }
        }
        return $clean;
    }

    /**
     * Run a source, using the cache when the source allows it.
     *
     * @param source $record
     * @param array $vars
     * @param array $filters Clean filters.
     * @param int|null $limit Row cap; null for the site setting.
     * @return dataset
     */
    public static function get_dataset(source $record, array $vars, array $filters, ?int $limit = null): dataset {
        $impl = source_impl::create($record);
        $limit = $limit ?? self::max_rows();
        $ttl = (int)$record->get('cachettl');
        if ($ttl <= 0) {
            return $impl->get_dataset($vars, $filters, $limit);
        }
        $cache = \cache::make('local_reportsdash', 'results');
        $key = $impl->cache_key($vars, $filters, $limit);
        $hit = $cache->get($key);
        if ($hit && isset($hit['time']) && $hit['time'] >= time() - $ttl) {
            return $hit['ds'];
        }
        $ds = $impl->get_dataset($vars, $filters, $limit);
        $cache->set($key, ['time' => time(), 'ds' => $ds]);
        return $ds;
    }

    /**
     * Site row cap.
     *
     * @return int
     */
    public static function max_rows(): int {
        $max = (int)get_config('local_reportsdash', 'maxrows');
        return $max > 0 ? $max : 5000;
    }

    /**
     * Data for a widget, ready for the JS renderer. The caller must have checked access to the dashboard.
     *
     * @param widget $widget
     * @param int $courseid Resolved course id.
     * @param array $rawfilters
     * @param array|null $columns Set to the source's columns (name, type), for the widget editor.
     * @return array
     */
    public static function widget_data(widget $widget, int $courseid, array $rawfilters, ?array &$columns = null): array {
        $config = $widget->get_json('config');
        $type = $widget->get('type');
        $columns = [];
        if ($type === 'text') {
            return ['type' => 'text'];
        }
        $record = new source($widget->get('sourceid'));
        $impl = source_impl::create($record);
        $filters = self::clean_filters(self::normalise_filters($rawfilters), $impl);
        $vars = self::context_vars($courseid, $filters);
        $drill = self::drill_of($rawfilters);
        $ds = self::apply_drill(self::get_dataset($record, $vars, $filters), $drill, (int)$widget->get('id'));
        $columns = $ds->columns;
        $tz = \core_date::get_user_timezone_object();
        $other = get_string('other', 'local_reportsdash');

        if ($type === 'table') {
            return [
                'type' => 'table',
                'drill' => true,
                'columns' => $ds->columns,
                'rows' => array_map('array_values', array_slice($ds->rows, 0, self::TABLE_MAX_ROWS)),
                'total' => count($ds->rows),
                'truncated' => $ds->truncated || count($ds->rows) > self::TABLE_MAX_ROWS,
            ];
        }

        $tconfig = isset($config['transform']) && is_array($config['transform']) ? $config['transform'] : [];
        if ($type === 'kpi') {
            $kpi = isset($config['kpi']) && is_array($config['kpi']) ? $config['kpi'] : [];
            $column = isset($kpi['column']) ? (string)$kpi['column'] : ($ds->columns ? $ds->columns[0]['name'] : '');
            $agg = isset($kpi['agg']) && in_array($kpi['agg'], transform::AGGS, true) ? $kpi['agg'] : 'none';
            $out = [
                'type' => 'kpi',
                'value' => transform::aggregate_all($ds, $column, $agg),
                'previous' => null,
                'format' => isset($kpi['format']) ? (string)$kpi['format'] : 'number',
                'decimals' => isset($kpi['decimals']) ? (int)$kpi['decimals'] : 0,
                'suffix' => isset($kpi['suffix']) ? (string)$kpi['suffix'] : '',
                'sparkline' => null,
            ];
            // Change against the previous period of the same length.
            if (
                !empty($kpi['compare']) && isset($filters['STARTTIME'], $filters['ENDTIME'])
                    && $filters['ENDTIME'] > $filters['STARTTIME']
            ) {
                $span = $filters['ENDTIME'] - $filters['STARTTIME'];
                $prevfilters = ['STARTTIME' => $filters['STARTTIME'] - $span, 'ENDTIME' => $filters['STARTTIME'] - 1] + $filters;
                $prev = self::apply_drill(
                    self::get_dataset($record, self::context_vars($courseid, $prevfilters), $prevfilters),
                    $drill,
                    (int)$widget->get('id')
                );
                $out['previous'] = transform::aggregate_all($prev, $column, $agg);
            }
            if (!empty($tconfig['dimension']) && $ds->rows) {
                $out['sparkline'] = (new transform($tconfig, $tz, $other))->apply($ds);
            }
            return $out;
        }

        $result = $ds->rows ? (new transform($tconfig, $tz, $other))->apply($ds)
            : ['labels' => [], 'series' => [], 'dimensiontype' => 'index'];
        $charttype = isset($config['charttype']) && in_array($config['charttype'], widget::CHART_TYPES, true)
            ? $config['charttype'] : 'bar';
        // A bar or slice can be picked to filter the other widgets when it stands for one value of a column.
        $dimension = trim((string)($tconfig['dimension'] ?? '')) ?: ($ds->columns[0]['name'] ?? '');
        $drillable = $dimension !== '' && in_array($ds->type_of($dimension), self::DRILL_TYPES, true)
            && !in_array($charttype, ['scatter', 'bubble'], true);
        return [
            'type' => 'chart',
            'drill' => $drillable ? $dimension : '',
            'charttype' => $charttype,
            'showlegend' => !isset($config['showlegend']) || !empty($config['showlegend']),
            'labels' => $result['labels'],
            'series' => $result['series'],
            'dimensiontype' => $result['dimensiontype'],
            'truncated' => $ds->truncated,
        ];
    }
}
