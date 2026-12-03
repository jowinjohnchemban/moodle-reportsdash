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
 * Block that embeds a dashboard, or one widget of it, from local_reportsdash.
 *
 * @package    block_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\output\dashboard as dashboard_output;
use local_reportsdash\persistent\dashboard;

/**
 * ReportsDash block: a dashboard, or one of its widgets, on a page.
 */
class block_reportsdash extends block_base {
    /**
     * Init.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_reportsdash');
    }

    /**
     * Use the configured title.
     */
    public function specialization() {
        if (!empty($this->config->title)) {
            $this->title = format_string($this->config->title, true, ['context' => $this->context]);
        }
    }

    /**
     * Where the block can go.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['all' => true];
    }

    /**
     * Several blocks per page.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return true;
    }

    /**
     * Has settings.
     *
     * @return bool
     */
    public function has_config() {
        return false;
    }

    /**
     * Content.
     *
     * @return stdClass
     */
    public function get_content() {
        global $OUTPUT;
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object)['text' => '', 'footer' => ''];

        $dashid = (int)($this->config->dashid ?? 0);
        if (!$dashid || !dashboard::record_exists($dashid)) {
            if ($this->page->user_is_editing()) {
                $this->content->text = html_writer::div(get_string('notconfigured', 'block_reportsdash'), 'text-muted');
            }
            return $this->content;
        }

        $dash = new dashboard($dashid);
        $courseid = (int)$this->page->course->id;
        try {
            $courseid = runner::resolve_courseid($dash, $courseid);
            $context = runner::view_context($dash, $courseid);
        } catch (moodle_exception $e) {
            return $this->content;
        }
        if (!access::can_view_dashboard($dash, $context)) {
            return $this->content;
        }

        $widgetid = (int)($this->config->widgetid ?? 0);
        // No filter bar in a block: it shows the dashboard's default period.
        $filters = dashboard_output::filters_from_request($dash, false);
        $renderable = new dashboard_output($dash, $courseid, $filters, $this->page->url, $widgetid ?: null, false);
        $this->content->text = $OUTPUT->render_from_template(
            'local_reportsdash/dashboard',
            $renderable->export_for_template($OUTPUT)
        );
        $this->content->footer = html_writer::link(
            new moodle_url(
                '/local/reportsdash/view.php',
                ['id' => $dashid] + ($courseid != SITEID && !$dash->get_courseid() ? ['courseid' => $courseid] : [])
            ),
            get_string('openfull', 'block_reportsdash')
        );
        return $this->content;
    }
}
