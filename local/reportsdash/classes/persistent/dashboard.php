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

namespace local_reportsdash\persistent;

/**
 * A dashboard: a canvas of widgets on a 12-column grid.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard extends \core\persistent {
    use json_fields;

    /** Table name. */
    const TABLE = 'local_reportsdash_dash';

    /** Number of grid columns. */
    const GRID_COLUMNS = 12;

    /** @var string[] Global filters a dashboard can show. */
    const FILTERS = ['daterange', 'course'];

    /** Looks: the site's theme, dark (a console on a wall screen), or as the device is set. */
    const THEMES = ['light', 'dark', 'auto'];

    /**
     * Chosen look.
     *
     * @return string One of THEMES.
     */
    public function get_theme(): string {
        $theme = (string)($this->get_json('settings')['theme'] ?? 'light');
        return in_array($theme, self::THEMES, true) ? $theme : 'light';
    }

    /**
     * Period the dashboard opens with, when its date filter is on.
     *
     * @return string One of runner::PERIODS except custom.
     */
    public function get_default_period(): string {
        $period = (string)($this->get_json('settings')['period'] ?? \local_reportsdash\local\runner::DEFAULT_PERIOD);
        return in_array($period, \local_reportsdash\local\runner::PERIODS, true) && $period !== 'custom'
            ? $period : \local_reportsdash\local\runner::DEFAULT_PERIOD;
    }

    /**
     * A site dashboard offered in every course (each course sees its own data), like a course report.
     *
     * @return bool
     */
    public function is_in_courses(): bool {
        return !$this->get_courseid() && !empty($this->get_json('settings')['incourses']);
    }

    /**
     * Properties.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'name' => ['type' => PARAM_TEXT],
            'description' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'descriptionformat' => ['type' => PARAM_INT, 'default' => FORMAT_HTML],
            'contextid' => ['type' => PARAM_INT, 'default' => function () {
                return \context_system::instance()->id;
            }],
            'ownerid' => ['type' => PARAM_INT, 'default' => 0],
            'layout' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'filters' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'settings' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'visible' => ['type' => PARAM_BOOL, 'default' => true],
        ];
    }

    /**
     * Validate layout JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_layout($value) {
        return self::check_json($value);
    }

    /**
     * Validate filters JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_filters($value) {
        return self::check_json($value);
    }

    /**
     * Validate settings JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_settings($value) {
        return self::check_json($value);
    }

    /**
     * Context of the dashboard.
     *
     * @return \context
     */
    public function get_context(): \context {
        return \context::instance_by_id($this->raw_get('contextid'));
    }

    /**
     * Course id when the dashboard belongs to a course, else 0.
     *
     * @return int
     */
    public function get_courseid(): int {
        $context = $this->get_context();
        return $context->contextlevel == CONTEXT_COURSE ? (int)$context->instanceid : 0;
    }

    /**
     * Widgets with their grid positions, in reading order.
     * Widgets missing from the stored layout are placed below the others.
     *
     * @return array List of ['widget' => widget, 'x' => int, 'y' => int, 'w' => int, 'h' => int].
     */
    public function get_placed_widgets(): array {
        $widgets = widget::get_records(['dashid' => $this->get('id')], 'id');
        $layout = [];
        foreach ($this->get_json('layout') as $item) {
            if (isset($item['widgetid'])) {
                $layout[(int)$item['widgetid']] = $item;
            }
        }
        $placed = [];
        $bottom = 0;
        foreach ($widgets as $w) {
            if (isset($layout[$w->get('id')])) {
                $item = self::clamp($layout[$w->get('id')]);
                $bottom = max($bottom, $item['y'] + $item['h']);
                $placed[] = ['widget' => $w] + $item;
            }
        }
        // Unplaced widgets go below: half width, two per row.
        $x = 0;
        foreach ($widgets as $w) {
            if (!isset($layout[$w->get('id')])) {
                $placed[] = ['widget' => $w, 'x' => $x, 'y' => $bottom, 'w' => 6, 'h' => 4];
                $x += 6;
                if ($x >= self::GRID_COLUMNS) {
                    $x = 0;
                    $bottom += 4;
                }
            }
        }
        usort($placed, function ($a, $b) {
            return [$a['y'], $a['x']] <=> [$b['y'], $b['x']];
        });
        return $placed;
    }

    /**
     * Keep a layout item inside the grid.
     *
     * @param array $item
     * @return array ['x','y','w','h']
     */
    public static function clamp(array $item): array {
        $w = max(1, min(self::GRID_COLUMNS, (int)($item['w'] ?? 6)));
        return [
            'x' => max(0, min(self::GRID_COLUMNS - $w, (int)($item['x'] ?? 0))),
            'y' => max(0, min(1000, (int)($item['y'] ?? 0))),
            'w' => $w,
            'h' => max(1, min(24, (int)($item['h'] ?? 4))),
        ];
    }

    /**
     * Set one widget's position, keeping the others.
     *
     * @param int $widgetid
     * @param array $pos ['x','y','w','h']
     * @return static
     */
    public function set_widget_position(int $widgetid, array $pos) {
        $layout = array_values(array_filter($this->get_json('layout'), function ($i) use ($widgetid) {
            return (int)($i['widgetid'] ?? 0) !== $widgetid;
        }));
        $layout[] = ['widgetid' => $widgetid] + self::clamp($pos);
        return $this->set_json('layout', $layout);
    }

    /**
     * Stored position of a widget, if any.
     *
     * @param int $widgetid
     * @return array|null
     */
    public function get_widget_position(int $widgetid): ?array {
        foreach ($this->get_json('layout') as $item) {
            if ((int)($item['widgetid'] ?? 0) === $widgetid) {
                return self::clamp($item);
            }
        }
        return null;
    }

    /**
     * Delete widgets, audiences and schedules along with the dashboard.
     */
    protected function before_delete() {
        global $DB;
        $DB->delete_records(widget::TABLE, ['dashid' => $this->get('id')]);
        $DB->delete_records(audience::TABLE, ['dashid' => $this->get('id')]);
        $DB->delete_records(schedule::TABLE, ['dashid' => $this->get('id')]);
    }
}
