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

use local_reportsdash\local\runner;
use local_reportsdash\local\widget_editor;

/**
 * Live preview in the widget editor: run unsaved widget settings and return the same payload as get_widget_data,
 * plus the source's columns. Nothing is saved.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_widget extends base {
    /**
     * Parameters.
     *
     * @return object
     */
    public static function execute_parameters() {
        return self::params([
            'dashid' => self::value(PARAM_INT, 'Dashboard id'),
            'widgetid' => self::value(PARAM_INT, 'Widget being edited, 0 for a new one', VALUE_DEFAULT, 0),
            'courseid' => self::value(PARAM_INT, 'Course of the page, 0 for none', VALUE_DEFAULT, 0),
            'filters' => self::value(PARAM_RAW, 'JSON object of filter values', VALUE_DEFAULT, '{}'),
            'settings' => self::value(PARAM_RAW, 'JSON object of widget form fields'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $dashid
     * @param int $widgetid
     * @param int $courseid
     * @param string $filters
     * @param string $settings
     * @return array
     */
    public static function execute(int $dashid, int $widgetid, int $courseid, string $filters, string $settings): array {
        $params = self::validate_parameters(self::execute_parameters(), ['dashid' => $dashid, 'widgetid' => $widgetid,
            'courseid' => $courseid, 'filters' => $filters, 'settings' => $settings]);

        [$dash, $widget] = widget_editor::load($params['widgetid'], $params['dashid']);
        self::validate_context($dash->get_context());
        widget_editor::require_edit($dash);
        $courseid = runner::resolve_courseid($dash, $params['courseid']);

        $data = json_decode($params['settings']);
        $raw = json_decode($params['filters'], true);
        $result = ['data' => '', 'columns' => '[]', 'error' => ''];
        try {
            $unsaved = widget_editor::build($dash, $widget, is_object($data) ? $data : new \stdClass());
            $columns = [];
            $payload = runner::widget_data($unsaved, $courseid, is_array($raw) ? $raw : [], $columns);
            $result['data'] = json_encode($payload);
            $result['columns'] = json_encode($columns);
        } catch (\moodle_exception $e) {
            // Shown in the preview, so the editor can fix the settings.
            $result['error'] = $e->getMessage();
        }
        return $result;
    }

    /**
     * Returns.
     *
     * @return object
     */
    public static function execute_returns() {
        return self::single([
            'data' => self::value(PARAM_RAW, 'JSON widget payload, empty on error'),
            'columns' => self::value(PARAM_RAW, 'JSON list of the source columns {name, type}'),
            'error' => self::value(PARAM_TEXT, 'Error message, empty when the preview ran'),
        ]);
    }
}
