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
 * A widget on a dashboard.
 *
 * Config keys: transform (see \local_reportsdash\local\transform), charttype, stacked, showlegend,
 * kpi (agg, column, format, compare), text (HTML for text widgets), pagesize (tables).
 *
 * @package    local_reportsdash
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget extends \core\persistent {
    use json_fields;

    /** Table name. */
    const TABLE = 'local_reportsdash_widget';

    /** @var string[] Widget types. */
    const TYPES = ['chart', 'kpi', 'table', 'text'];

    /** @var string[] Chart presets; the JS renderer maps them onto Chart.js types and options. */
    const CHART_TYPES = ['bar', 'hbar', 'stackedbar', 'line', 'area', 'pie', 'doughnut', 'radar', 'polarArea',
        'scatter', 'bubble', 'barline'];

    /**
     * Properties.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'dashid' => ['type' => PARAM_INT],
            'type' => ['type' => PARAM_ALPHA, 'default' => 'chart', 'choices' => self::TYPES],
            'title' => ['type' => PARAM_TEXT, 'default' => ''],
            'sourceid' => ['type' => PARAM_INT, 'default' => 0],
            'config' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
        ];
    }

    /**
     * Validate config JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_config($value) {
        return self::check_json($value);
    }

    /**
     * The source must exist, except for text widgets.
     *
     * @param int $value
     * @return true|\lang_string
     */
    protected function validate_sourceid($value) {
        if ($this->raw_get('type') === 'text') {
            return true;
        }
        if (!$value || !source::record_exists($value)) {
            return new \lang_string('invalidsource', 'local_reportsdash');
        }
        return true;
    }

    /**
     * The dashboard.
     *
     * @return dashboard
     */
    public function get_dashboard(): dashboard {
        return new dashboard($this->get('dashid'));
    }

    /**
     * Remove the widget from its dashboard's layout.
     *
     * @param bool $result
     */
    protected function after_delete($result) {
        if (!$result || !dashboard::record_exists($this->get('dashid'))) {
            return;
        }
        $dash = $this->get_dashboard();
        $id = (int)$this->get('id');
        $layout = array_values(array_filter($dash->get_json('layout'), function($i) use ($id) {
            return (int)($i['widgetid'] ?? 0) !== $id;
        }));
        $dash->set_json('layout', $layout);
        $dash->update();
    }
}
