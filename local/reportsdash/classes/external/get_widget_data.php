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

namespace local_reportsdash\external;

use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\widget;

/**
 * Return chart-ready data for one widget.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_widget_data extends base {
    /**
     * Parameters.
     *
     * @return object
     */
    public static function execute_parameters() {
        return self::params([
            'widgetid' => self::value(PARAM_INT, 'Widget id'),
            'courseid' => self::value(PARAM_INT, 'Course of the page the widget is shown on, 0 for none', VALUE_DEFAULT, 0),
            'filters' => self::value(PARAM_RAW, 'JSON object of filter values', VALUE_DEFAULT, '{}'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $widgetid
     * @param int $courseid
     * @param string $filters
     * @return array
     */
    public static function execute(int $widgetid, int $courseid = 0, string $filters = '{}'): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['widgetid' => $widgetid, 'courseid' => $courseid, 'filters' => $filters]
        );

        $widget = new widget($params['widgetid']);
        $dash = $widget->get_dashboard();
        $courseid = runner::resolve_courseid($dash, $params['courseid']);
        $context = runner::view_context($dash, $courseid);
        self::validate_context($context);
        access::require_view_dashboard($dash, $context);

        $raw = json_decode($params['filters'], true);
        $data = runner::widget_data($widget, $courseid, is_array($raw) ? $raw : []);
        return ['data' => json_encode($data)];
    }

    /**
     * Returns.
     *
     * @return object
     */
    public static function execute_returns() {
        return self::single([
            'data' => self::value(PARAM_RAW, 'JSON widget payload'),
        ]);
    }
}
