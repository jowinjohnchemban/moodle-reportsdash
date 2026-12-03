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

use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Turning widget form data into widgets, shared by the edit page, the modal editor and the live preview.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget_editor {
    /**
     * Dashboard and widget for a request: an existing widget by id, or a new one on a dashboard.
     *
     * @param int $id Widget id, 0 for a new widget.
     * @param int $dashid Dashboard id, used when $id is 0.
     * @return array [dashboard, widget|null]
     */
    public static function load(int $id, int $dashid): array {
        if ($id) {
            $widget = new widget($id);
            $dash = $widget->get_dashboard();
            if ($dashid && (int)$dash->get('id') !== $dashid) {
                throw new \moodle_exception('invalidrecord', 'error', '', widget::TABLE);
            }
            return [$dash, $widget];
        }
        return [new dashboard($dashid), null];
    }

    /**
     * Throw unless the user can edit the dashboard.
     *
     * @param dashboard $dash
     */
    public static function require_edit(dashboard $dash) {
        if (!access::can_edit_dashboard($dash)) {
            throw new \required_capability_exception(
                $dash->get_context(),
                'local/reportsdash:managedashboards',
                'nopermissions',
                ''
            );
        }
    }

    /**
     * Sources the user may pick, keeping the widget's current one even if it is no longer shared.
     *
     * @param widget|null $widget
     * @return array id => name
     */
    public static function sources_for(?widget $widget): array {
        $sources = [];
        foreach (source::get_records([], 'name') as $src) {
            if (access::can_use_source($src) || ($widget && (int)$widget->get('sourceid') === (int)$src->get('id'))) {
                $sources[$src->get('id')] = format_string($src->get('name'));
            }
        }
        return $sources;
    }

    /**
     * May the widget use this source? Its saved source is always allowed.
     *
     * @param int $sourceid
     * @param widget|null $widget
     * @return bool
     */
    public static function can_pick_source(int $sourceid, ?widget $widget): bool {
        if (!$sourceid || !source::record_exists($sourceid)) {
            return false;
        }
        if ($widget && (int)$widget->get('sourceid') === $sourceid) {
            return true;
        }
        return access::can_use_source(new source($sourceid));
    }

    /**
     * Columns of a source, from a small sample run. Empty when unknown (no rows or an error).
     *
     * @param int $sourceid
     * @param int $courseid
     * @return array [['name' => string, 'type' => string]]
     */
    public static function columns_of(int $sourceid, int $courseid): array {
        try {
            $sample = runner::get_dataset(new source($sourceid), runner::context_vars($courseid ?: SITEID), [], 50);
            return $sample->columns;
        } catch (\moodle_exception $e) {
            return [];
        }
    }

    /**
     * Read a value from form data that may be partial (the live preview sends only what the form shows).
     *
     * @param object $data
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    protected static function field($data, string $name, $default) {
        return isset($data->$name) && $data->$name !== null ? $data->$name : $default;
    }

    /**
     * Widget config JSON from form data.
     *
     * @param object $data
     * @return array
     */
    public static function config_from_data($data): array {
        $f = function (string $name, $default) use ($data) {
            return self::field($data, $name, $default);
        };
        $text = $f('text_editor', ['text' => '', 'format' => FORMAT_HTML]);
        $charttype = (string)$f('charttype', 'bar');
        $kpiagg = (string)$f('kpiagg', 'none');
        $kpiformat = (string)$f('kpiformat', 'number');
        return [
            'charttype' => in_array($charttype, widget::CHART_TYPES, true) ? $charttype : 'bar',
            'showlegend' => !empty($f('showlegend', 1)),
            'transform' => [
                'dimension' => trim((string)$f('dimension', '')),
                'bucket' => in_array($f('bucket', 'none'), transform::BUCKETS, true) ? $f('bucket', 'none') : 'none',
                'series' => \local_reportsdash\form\widget_form::parse_series((string)$f('series', '')),
                'splitby' => trim((string)$f('splitby', '')),
                'sort' => (string)$f('sort', 'none'),
                'limit' => max(0, (int)$f('limit', 0)),
                'other' => !empty($f('other', 0)),
            ],
            'kpi' => [
                'column' => trim((string)$f('kpicolumn', '')),
                'agg' => in_array($kpiagg, transform::AGGS, true) ? $kpiagg : 'none',
                'format' => in_array($kpiformat, ['number', 'percent', 'duration'], true) ? $kpiformat : 'number',
                'decimals' => max(0, min(6, (int)$f('kpidecimals', 0))),
                'suffix' => clean_param((string)$f('kpisuffix', ''), PARAM_TEXT),
                'compare' => !empty($f('kpicompare', 0)),
                'icon' => in_array($f('kpiicon', 'auto'), array_merge(['auto', 'none'], array_keys(widget::KPI_ICONS)), true)
                    ? (string)$f('kpiicon', 'auto') : 'auto',
            ],
            'note' => trim(clean_param((string)$f('note', ''), PARAM_TEXT)),
            'text' => is_array($text) ? (string)($text['text'] ?? '') : '',
            'textformat' => is_array($text) ? (int)($text['format'] ?? FORMAT_HTML) : FORMAT_HTML,
        ];
    }

    /**
     * Form values for a widget (or defaults for a new one).
     *
     * @param dashboard $dash
     * @param widget|null $widget
     * @return array
     */
    public static function form_data(dashboard $dash, ?widget $widget): array {
        if (!$widget) {
            return ['dashid' => $dash->get('id'), 'type' => 'chart', 'w' => 6, 'h' => 4];
        }
        $config = $widget->get_json('config');
        $t = $config['transform'] ?? [];
        $kpi = $config['kpi'] ?? [];
        $pos = $dash->get_widget_position((int)$widget->get('id')) ?: ['w' => 6, 'h' => 4];
        return [
            'id' => $widget->get('id'),
            'dashid' => $dash->get('id'),
            'title' => $widget->get('title'),
            'type' => $widget->get('type'),
            'sourceid' => $widget->get('sourceid'),
            'charttype' => $config['charttype'] ?? 'bar',
            'showlegend' => !isset($config['showlegend']) || $config['showlegend'],
            'dimension' => $t['dimension'] ?? '',
            'bucket' => $t['bucket'] ?? 'none',
            'series' => \local_reportsdash\form\widget_form::format_series($t['series'] ?? []),
            'splitby' => $t['splitby'] ?? '',
            'sort' => $t['sort'] ?? 'none',
            'limit' => $t['limit'] ?? 0,
            'other' => !empty($t['other']),
            'kpicolumn' => $kpi['column'] ?? '',
            'kpiagg' => $kpi['agg'] ?? 'none',
            'kpiformat' => $kpi['format'] ?? 'number',
            'kpidecimals' => $kpi['decimals'] ?? 0,
            'kpisuffix' => $kpi['suffix'] ?? '',
            'kpicompare' => !empty($kpi['compare']),
            'kpiicon' => $kpi['icon'] ?? 'auto',
            'text_editor' => ['text' => $config['text'] ?? '', 'format' => $config['textformat'] ?? FORMAT_HTML],
            'note' => $config['note'] ?? '',
            'w' => $pos['w'],
            'h' => $pos['h'],
        ];
    }

    /**
     * An unsaved widget built from form data, for the live preview and for saving.
     *
     * @param dashboard $dash
     * @param widget|null $widget Existing widget, or null.
     * @param object $data
     * @return widget
     */
    public static function build(dashboard $dash, ?widget $widget, $data): widget {
        $type = (string)self::field($data, 'type', 'chart');
        if (!in_array($type, widget::TYPES, true)) {
            throw new \invalid_parameter_exception('Unknown widget type');
        }
        $sourceid = $type === 'text' ? 0 : (int)self::field($data, 'sourceid', 0);
        if ($type !== 'text' && !self::can_pick_source($sourceid, $widget)) {
            throw new \moodle_exception('invalidsource', 'local_reportsdash');
        }
        $record = $widget ? new widget($widget->get('id')) : new widget(0, (object)['dashid' => $dash->get('id')]);
        $record->set('title', clean_param((string)self::field($data, 'title', ''), PARAM_TEXT));
        $record->set('type', $type);
        $record->set('sourceid', $sourceid);
        $record->set_json('config', self::config_from_data($data));
        return $record;
    }

    /**
     * Save form data: the widget and its size on the grid. New widgets go below everything else.
     *
     * @param dashboard $dash
     * @param widget|null $widget
     * @param object $data
     * @return widget
     */
    public static function save(dashboard $dash, ?widget $widget, $data): widget {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $record = self::build($dash, $widget, $data);
        $record->save();

        $dash = new dashboard($dash->get('id'));
        $pos = $dash->get_widget_position((int)$record->get('id'));
        if ($pos === null) {
            $bottom = 0;
            foreach ($dash->get_json('layout') as $item) {
                $c = dashboard::clamp($item);
                $bottom = max($bottom, $c['y'] + $c['h']);
            }
            $pos = ['x' => 0, 'y' => $bottom];
        }
        $pos['w'] = (int)self::field($data, 'w', $pos['w'] ?? 6);
        $pos['h'] = (int)self::field($data, 'h', $pos['h'] ?? 4);
        $dash->set_widget_position((int)$record->get('id'), $pos);
        $dash->update();
        $transaction->allow_commit();
        return $record;
    }

    /**
     * Replace the whole layout, e.g. after dragging on the canvas. Unknown widget ids are ignored.
     *
     * @param dashboard $dash
     * @param array $items [['id' => int, 'x' => int, 'y' => int, 'w' => int, 'h' => int]]
     * @return array The stored layout.
     */
    public static function save_layout(dashboard $dash, array $items): array {
        $ids = [];
        foreach (widget::get_records(['dashid' => $dash->get('id')]) as $w) {
            $ids[(int)$w->get('id')] = true;
        }
        $layout = [];
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? $item['widgetid'] ?? 0);
            if (isset($ids[$id])) {
                $layout[$id] = ['widgetid' => $id] + dashboard::clamp($item);
            }
        }
        // Keep the stored position of widgets the request did not mention.
        foreach ($dash->get_json('layout') as $item) {
            $id = (int)($item['widgetid'] ?? 0);
            if (isset($ids[$id]) && !isset($layout[$id])) {
                $layout[$id] = ['widgetid' => $id] + dashboard::clamp($item);
            }
        }
        $dash->set_json('layout', array_values($layout));
        $dash->update();
        return array_values($layout);
    }
}
