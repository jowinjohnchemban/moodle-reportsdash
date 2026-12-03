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

use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\dashboard;

/**
 * Save widget positions after they are dragged or resized on the canvas.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_layout extends base {
    /**
     * Parameters.
     *
     * @return object
     */
    public static function execute_parameters() {
        return self::params([
            'dashid' => self::value(PARAM_INT, 'Dashboard id'),
            'layout' => self::value(PARAM_RAW, 'JSON list of {id, x, y, w, h}'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $dashid
     * @param string $layout
     * @return array
     */
    public static function execute(int $dashid, string $layout): array {
        $params = self::validate_parameters(self::execute_parameters(), ['dashid' => $dashid, 'layout' => $layout]);
        $dash = new dashboard($params['dashid']);
        self::validate_context($dash->get_context());
        widget_editor::require_edit($dash);

        $items = json_decode($params['layout'], true);
        if (!is_array($items)) {
            throw new \invalid_parameter_exception('Layout must be a JSON list');
        }
        $stored = widget_editor::save_layout($dash, array_filter($items, 'is_array'));
        return ['saved' => count($stored)];
    }

    /**
     * Returns.
     *
     * @return object
     */
    public static function execute_returns() {
        return self::single([
            'saved' => self::value(PARAM_INT, 'Number of widgets placed'),
        ]);
    }
}
