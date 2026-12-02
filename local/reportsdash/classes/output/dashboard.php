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
use local_reportsdash\persistent\dashboard as dashboard_record;

/**
 * A dashboard canvas: filter bar plus widgets on the grid. Used by view.php and block_reportsdash.
 *
 * @package    local_reportsdash
 * @copyright  2026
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
    public function __construct(dashboard_record $dash, int $courseid, array $filters, \moodle_url $pageurl,
            ?int $onlywidget = null, bool $showheader = true) {
        $this->dash = $dash;
        $this->courseid = $courseid;
        $this->filters = $filters;
        $this->pageurl = $pageurl;
        $this->onlywidget = $onlywidget;
        $this->showheader = $showheader;
    }

    /**
     * Read filter values from the request (dates as Y-m-d in the user's timezone).
     *
     * @return array ['starttime' => int, 'endtime' => int, 'courses' => int]
     */
    public static function filters_from_request(): array {
        $filters = [];
        $start = optional_param('startdate', '', PARAM_RAW_TRIMMED);
        $end = optional_param('enddate', '', PARAM_RAW_TRIMMED);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $start, $m)) {
            $filters['starttime'] = make_timestamp((int)$m[1], (int)$m[2], (int)$m[3], 0, 0, 0);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $end, $m)) {
            $filters['endtime'] = make_timestamp((int)$m[1], (int)$m[2], (int)$m[3], 23, 59, 59);
        }
        $course = optional_param('filtercourse', 0, PARAM_INT);
        if ($course && access::can_use_course($course)) {
            $filters['courses'] = $course;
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
        $canexport = has_capability('local/reportsdash:export',
            $this->courseid && $this->courseid != SITEID ? \context_course::instance($this->courseid) : $context);

        $widgets = [];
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
                'colstart' => $this->onlywidget ? 1 : $placed['x'] + 1,
                'rowstart' => $this->onlywidget ? 1 : $placed['y'] + 1,
                'w' => $this->onlywidget ? 12 : $placed['w'],
                'h' => $this->onlywidget ? max(4, $placed['h']) : $placed['h'],
                'canedit' => $canedit,
                'canexport' => $canexport && $w->get('type') !== 'text',
            ];
            if ($item['istext']) {
                $item['text'] = format_text($config['text'] ?? '', $config['textformat'] ?? FORMAT_HTML, ['context' => $context]);
            }
            if ($canedit) {
                $item['editurl'] = (new \moodle_url('/local/reportsdash/edit_widget.php', ['id' => $w->get('id')]))->out(false);
                $item['deleteurl'] = (new \moodle_url('/local/reportsdash/edit_widget.php',
                    ['id' => $w->get('id'), 'action' => 'delete']))->out(false);
            }
            if ($item['canexport']) {
                $params = ['widgetid' => $w->get('id'), 'courseid' => $this->courseid] + $this->url_filters();
                $item['exporturl'] = (new \moodle_url('/local/reportsdash/export.php', $params + ['format' => 'csv']))->out(false);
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
        foreach ($this->pageurl->params() as $name => $value) {
            if (!in_array($name, ['startdate', 'enddate', 'filtercourse'], true)) {
                $hidden[] = ['name' => $name, 'value' => $value];
            }
        }

        return [
            'id' => $id,
            'uniqid' => \html_writer::random_id('rd'),
            'name' => format_string($dash->get('name'), true, ['context' => $context]),
            'description' => $dash->get('description') ? format_text($dash->get('description'),
                $dash->get('descriptionformat'), ['context' => $context]) : '',
            'showheader' => $this->showheader,
            'canedit' => $canedit && $this->showheader,
            'editurl' => (new \moodle_url('/local/reportsdash/edit_dashboard.php', ['id' => $id]))->out(false),
            'addwidgeturl' => (new \moodle_url('/local/reportsdash/edit_widget.php', ['dashid' => $id]))->out(false),
            'hasfilters' => ($hasdaterange || $hascourse) && $this->showheader,
            'filteraction' => $this->pageurl->out_omit_querystring(),
            'hiddenparams' => $hidden,
            'hasdaterange' => $hasdaterange,
            'startdate' => isset($this->filters['starttime']) ? userdate($this->filters['starttime'], '%Y-%m-%d', 99, false) : '',
            'enddate' => isset($this->filters['endtime']) ? userdate($this->filters['endtime'], '%Y-%m-%d', 99, false) : '',
            'hascourse' => $hascourse,
            'courses' => $courses,
            'widgets' => $widgets,
            'haswidgets' => !empty($widgets),
            'jsconfig' => json_encode(['courseid' => $this->courseid, 'filters' => (object)$this->filters]),
        ];
    }

    /**
     * Filters as URL parameters (for export links).
     *
     * @return array
     */
    protected function url_filters(): array {
        $params = [];
        foreach ($this->filters as $k => $v) {
            $params['f_' . $k] = $v;
        }
        return $params;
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
