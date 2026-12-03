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

namespace local_reportsdash\output;

use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\dashboard as dashboard_record;

/**
 * A dashboard canvas: filter bar plus widgets on the grid. Used by view.php and block_reportsdash.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard implements \renderable, \templatable {
    /** @var dashboard_record */
    protected $dash;

    /** @var int Resolved course id. */
    protected $courseid;

    /** @var array Filter values: starttime, endtime, courses. */
    protected $filters;

    /** @var \moodle_url Page the filter form submits to. */
    protected $pageurl;

    /** @var int|null Show only this widget (block "single widget" mode). */
    protected $onlywidget;

    /** @var bool Show the header (name, description, edit buttons). */
    protected $showheader;

    /**
     * Constructor.
     *
     * @param dashboard_record $dash
     * @param int $courseid Resolved course id.
     * @param array $filters
     * @param \moodle_url $pageurl
     * @param int|null $onlywidget
     * @param bool $showheader
     */
    public function __construct(
        dashboard_record $dash,
        int $courseid,
        array $filters,
        \moodle_url $pageurl,
        ?int $onlywidget = null,
        bool $showheader = true
    ) {
        $this->dash = $dash;
        $this->courseid = $courseid;
        $this->filters = $filters;
        $this->pageurl = $pageurl;
        $this->onlywidget = $onlywidget;
        $this->showheader = $showheader;
    }

    /**
     * Filter values from the request (a period, or dates as Y-m-d in the user's timezone), or only the
     * dashboard's default period when $fromrequest is false (the block, which has no filter bar).
     *
     * @param dashboard_record|null $dash Its date filter and default period; without one, all time.
     * @param bool $fromrequest
     * @return array ['period' => string, 'starttime' => int, 'endtime' => int, 'courses' => int, drill fields]
     */
    public static function filters_from_request(?dashboard_record $dash = null, bool $fromrequest = true): array {
        $filters = [];
        $hasdates = !$dash || !empty($dash->get_json('filters')['daterange']);
        if ($hasdates) {
            $period = $fromrequest ? optional_param('period', '', PARAM_ALPHANUM) : '';
            $start = $fromrequest ? runner::parse_date(optional_param('startdate', '', PARAM_RAW_TRIMMED)) : 0;
            $end = $fromrequest ? runner::parse_date(optional_param('enddate', '', PARAM_RAW_TRIMMED), true) : 0;
            if (!in_array($period, runner::PERIODS, true)) {
                $period = ($start || $end) ? 'custom' : ($dash ? $dash->get_default_period() : 'all');
            }
            $filters['period'] = $period;
            if ($range = runner::period_range($period)) {
                [$start, $end] = $range;
            } else if ($period === 'all') {
                $start = $end = 0;
            }
            if ($start) {
                $filters['starttime'] = $start;
            }
            if ($end) {
                $filters['endtime'] = $end;
            }
        }
        if (!$fromrequest) {
            return $filters;
        }
        $course = optional_param('filtercourse', 0, PARAM_INT);
        if ($course && access::can_use_course($course)) {
            $filters['courses'] = $course;
        }
        $drill = runner::drill_of([
            'drillcol' => optional_param('drillcol', '', PARAM_TEXT),
            'drillval' => optional_param('drillval', null, PARAM_TEXT),
            'drillfrom' => optional_param('drillfrom', 0, PARAM_INT),
        ]);
        if ($drill) {
            $filters += ['drillcol' => $drill['column'], 'drillval' => $drill['value'], 'drillfrom' => $drill['from']];
        }
        return $filters;
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output) {
        $dash = $this->dash;
        $id = (int)$dash->get('id');
        $context = $dash->get_context();
        $canedit = access::can_edit_dashboard($dash);
        $canexport = has_capability(
            'local/reportsdash:export',
            $this->courseid && $this->courseid != SITEID ? \context_course::instance($this->courseid) : $context
        );

        $widgets = [];
        $sourceinfo = [];
        foreach ($dash->get_placed_widgets() as $placed) {
            $w = $placed['widget'];
            if ($this->onlywidget && (int)$w->get('id') !== $this->onlywidget) {
                continue;
            }
            $config = $w->get_json('config');
            $item = [
                'id' => $w->get('id'),
                'title' => format_string($w->get('title'), true, ['context' => $context]),
                'type' => $w->get('type'),
                'istext' => $w->get('type') === 'text',
                'x' => $this->onlywidget ? 0 : $placed['x'],
                'y' => $this->onlywidget ? 0 : $placed['y'],
                'colstart' => $this->onlywidget ? 1 : $placed['x'] + 1,
                'rowstart' => $this->onlywidget ? 1 : $placed['y'] + 1,
                'w' => $this->onlywidget ? 12 : $placed['w'],
                'h' => $this->onlywidget ? max(4, $placed['h']) : $placed['h'],
                'canedit' => $canedit,
                'canexport' => $canexport && $w->get('type') !== 'text',
            ];
            // The tip: the widget's own note, else what its data source says it shows.
            $sourceid = (int)$w->get('sourceid');
            if (!$item['istext'] && $sourceid && !array_key_exists($sourceid, $sourceinfo)) {
                $src = \local_reportsdash\persistent\source::get_record(['id' => $sourceid]);
                $sourceinfo[$sourceid] = $src ? trim(html_to_text(format_text(
                    (string)$src->get('description'),
                    FORMAT_HTML,
                    ['context' => $context]
                ), 0, false)) : '';
            }
            $note = trim((string)($config['note'] ?? ''));
            // Plain text: the template escapes it.
            $item['info'] = $note !== '' ? format_string($note, true, ['context' => $context, 'escape' => false])
                : ($item['istext'] ? '' : ($sourceinfo[$sourceid] ?? ''));
            $item['hasmenu'] = $canedit || $item['canexport'];
            if ($w->get('type') === 'kpi' && ($icon = $w->get_kpi_icon())) {
                $item['kpiicon'] = $output->pix_icon($icon, '');
            }
            if ($item['istext']) {
                $item['text'] = format_text($config['text'] ?? '', $config['textformat'] ?? FORMAT_HTML, ['context' => $context]);
            }
            if ($canedit) {
                $item['editurl'] = (new \moodle_url('/local/reportsdash/edit_widget.php', ['id' => $w->get('id')]))->out(false);
                $item['deleteurl'] = (new \moodle_url(
                    '/local/reportsdash/edit_widget.php',
                    ['id' => $w->get('id'), 'action' => 'delete']
                ))->out(false);
            }
            if ($item['canexport']) {
                $params = ['widgetid' => $w->get('id'), 'courseid' => $this->courseid] + $this->filter_params();
                $item['exporturl'] = (new \moodle_url('/local/reportsdash/export.php', $params + ['format' => 'csv']))->out(false);
                $item['excelurl'] = (new \moodle_url('/local/reportsdash/export.php', $params + ['format' => 'excel']))->out(false);
                $item['detailsurl'] = (new \moodle_url(
                    '/local/reportsdash/details.php',
                    ['widgetid' => $w->get('id')] + ($this->courseid != SITEID ? ['courseid' => $this->courseid] : [])
                    + $this->filter_params()
                ))->out(false);
            }
            $widgets[] = $item;
        }

        $enabled = $dash->get_json('filters');
        $hasdaterange = !empty($enabled['daterange']);
        $hascourse = !empty($enabled['course']) && !$dash->get_courseid();
        $courses = [];
        if ($hascourse) {
            foreach (self::course_options() as $cid => $cname) {
                $courses[] = ['id' => $cid, 'name' => $cname, 'selected' => ($this->filters['courses'] ?? 0) == $cid];
            }
        }
        $hidden = [];
        // Activity widgets are empty until the nightly summary has been made once: say so.
        $preparing = false;
        if (\local_reportsdash\local\stats::is_pending()) {
            foreach ($dash->get_placed_widgets() as $placed) {
                if ($this->onlywidget && (int)$placed['widget']->get('id') !== $this->onlywidget) {
                    continue;
                }
                if (self::uses_summary((int)$placed['widget']->get('sourceid'))) {
                    $preparing = true;
                    break;
                }
            }
        }
        $prepareurl = '';
        if ($preparing && has_capability('moodle/site:config', \context_system::instance())) {
            $prepareurl = (new \moodle_url(
                '/local/reportsdash/prepare.php',
                ['returnurl' => $this->pageurl->out_as_local_url(false)]
            ))->out(false);
        }

        $canexportdash = $canexport && $this->showheader && !$this->onlywidget && !empty($widgets);
        $period = $this->filters['period'] ?? '';
        $periods = [];
        foreach (runner::PERIODS as $p) {
            $periods[] = ['value' => $p, 'label' => get_string('period_' . $p, 'local_reportsdash'), 'selected' => $p === $period];
        }
        foreach ($this->pageurl->params() as $name => $value) {
            if (!in_array($name, array_merge(['period', 'startdate', 'enddate', 'filtercourse'], runner::DRILL_FIELDS), true)) {
                $hidden[] = ['name' => $name, 'value' => $value];
            }
        }

        return [
            'id' => $id,
            'uniqid' => \html_writer::random_id('rd'),
            'themeclass' => $dash->get_theme() === 'light' ? '' : 'rd-themed rd-theme-' . $dash->get_theme(),
            'name' => format_string($dash->get('name'), true, ['context' => $context]),
            'description' => $dash->get('description') ? format_text(
                $dash->get('description'),
                $dash->get('descriptionformat'),
                ['context' => $context]
            ) : '',
            'showheader' => $this->showheader,
            'canedit' => $canedit && $this->showheader,
            'caneditlayout' => $canedit && $this->showheader && !$this->onlywidget,
            'canexportdash' => $canexportdash,
            'preparing' => $preparing,
            'prepareurl' => $prepareurl,
            'sesskey' => sesskey(),
            'scheduleurl' => $canexportdash && $canedit
                ? (new \moodle_url('/local/reportsdash/schedules.php', ['dashid' => $id]))->out(false) : '',
            'editurl' => (new \moodle_url('/local/reportsdash/edit_dashboard.php', ['id' => $id]))->out(false),
            'addwidgeturl' => (new \moodle_url('/local/reportsdash/edit_widget.php', ['dashid' => $id]))->out(false),
            'hasfilters' => ($hasdaterange || $hascourse) && $this->showheader,
            'filteraction' => $this->pageurl->out_omit_querystring(),
            'hiddenparams' => $hidden,
            'hasdaterange' => $hasdaterange,
            'periods' => $periods,
            'iscustom' => $period === 'custom',
            'periodlabel' => $hasdaterange && $period && $period !== 'custom'
                ? get_string('period_' . $period, 'local_reportsdash') : '',
            'startdate' => isset($this->filters['starttime']) ? userdate($this->filters['starttime'], '%Y-%m-%d', 99, false) : '',
            'enddate' => isset($this->filters['endtime']) ? userdate($this->filters['endtime'], '%Y-%m-%d', 99, false) : '',
            'hascourse' => $hascourse,
            'courses' => $courses,
            'widgets' => $widgets,
            'haswidgets' => !empty($widgets),
            'jsconfig' => json_encode([
                'dashid' => $id,
                'courseid' => $this->courseid,
                'filters' => (object)$this->filter_params(),
                'name' => format_string($dash->get('name'), true, ['context' => $context]),
                'canedit' => $canedit && $this->showheader && !$this->onlywidget,
            ]),
        ];
    }

    /**
     * Filters as the filter bar's URL parameters (startdate, enddate, filtercourse), for export links and the JS.
     *
     * @return array
     */
    protected function filter_params(): array {
        $params = [];
        $period = $this->filters['period'] ?? '';
        if ($period) {
            $params['period'] = $period;
        }
        // A named period is worked out again on each request, so a link keeps meaning "the last 7 days".
        if (!$period || $period === 'custom') {
            if (!empty($this->filters['starttime'])) {
                $params['startdate'] = userdate($this->filters['starttime'], '%Y-%m-%d', 99, false);
            }
            if (!empty($this->filters['endtime'])) {
                $params['enddate'] = userdate($this->filters['endtime'], '%Y-%m-%d', 99, false);
            }
        }
        if (!empty($this->filters['courses'])) {
            $params['filtercourse'] = (int)$this->filters['courses'];
        }
        if (isset($this->filters['drillcol'], $this->filters['drillval'])) {
            $params['drillcol'] = $this->filters['drillcol'];
            $params['drillval'] = $this->filters['drillval'];
            $params['drillfrom'] = (int)($this->filters['drillfrom'] ?? 0);
        }
        return $params;
    }

    /**
     * Whether a source is a pre-built report that reads the activity summary.
     *
     * @param int $sourceid
     * @return bool
     */
    protected static function uses_summary(int $sourceid): bool {
        static $known = [];
        if (!array_key_exists($sourceid, $known)) {
            $src = $sourceid ? \local_reportsdash\persistent\source::get_record(['id' => $sourceid]) : null;
            $report = $src && $src->get('type') === \local_reportsdash\persistent\source::TYPE_BUILTIN
                ? \local_reportsdash\local\builtin\registry::get((string)($src->get_json('config')['report'] ?? '')) : null;
            $known[$sourceid] = $report && $report->uses_summary();
        }
        return $known[$sourceid];
    }

    /**
     * Courses offered in the course filter.
     *
     * @return array id => name
     */
    public static function course_options(): array {
        $options = [];
        if (has_capability('local/reportsdash:viewall', \context_system::instance())) {
            $courses = get_courses('all', 'c.fullname ASC', 'c.id, c.fullname');
            unset($courses[SITEID]);
            $courses = array_slice($courses, 0, 1000, true);
        } else {
            $courses = enrol_get_my_courses(['id', 'fullname'], 'fullname ASC');
        }
        foreach ($courses as $c) {
            $options[$c->id] = format_string($c->fullname, true, ['context' => \context_course::instance($c->id)]);
        }
        return $options;
    }
}
