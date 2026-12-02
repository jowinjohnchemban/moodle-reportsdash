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

namespace local_reportsdash\form;

use local_reportsdash\local\transform;
use local_reportsdash\persistent\widget;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit a widget. Phase 2 replaces this page with a modal editor and live preview.
 *
 * Custom data: 'sources' (id => name), 'columns' (column names of the saved source, may be empty),
 * 'columnsource' (id of the source those columns belong to).
 *
 * @package    local_reportsdash
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget_form extends \moodleform {

    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $sources = $this->_customdata['sources'] ?? [];
        $columns = $this->_customdata['columns'] ?? [];
        $s = function($key) {
            return get_string($key, 'local_reportsdash');
        };

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'dashid');
        $mform->setType('dashid', PARAM_INT);

        $mform->addElement('text', 'title', get_string('title', 'local_reportsdash'), ['size' => 50]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $types = [];
        foreach (widget::TYPES as $t) {
            $types[$t] = $s('widget_' . $t);
        }
        $mform->addElement('select', 'type', $s('widgettype'), $types);

        $mform->addElement('select', 'sourceid', $s('source'), [0 => get_string('choosedots')] + $sources);
        $mform->hideIf('sourceid', 'type', 'eq', 'text');
        if ($columns) {
            $mform->addElement('static', 'columnlist', $s('availablecolumns'),
                \html_writer::tag('code', s(implode(', ', $columns))));
            $mform->hideIf('columnlist', 'type', 'eq', 'text');
        }

        // Chart options.
        $mform->addElement('header', 'chartheader', $s('chartoptions'));
        $charttypes = [];
        foreach (widget::CHART_TYPES as $t) {
            $charttypes[$t] = $s('chart_' . strtolower($t));
        }
        $mform->addElement('select', 'charttype', $s('charttype'), $charttypes);
        $mform->addElement('advcheckbox', 'showlegend', $s('showlegend'));
        $mform->setDefault('showlegend', 1);
        $mform->hideIf('charttype', 'type', 'neq', 'chart');
        $mform->hideIf('showlegend', 'type', 'neq', 'chart');

        // Data mapping, for charts and KPI sparklines.
        $mform->addElement('header', 'dataheader', $s('datamapping'));
        $mform->addElement('text', 'dimension', $s('dimension'));
        $mform->setType('dimension', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('dimension', 'dimension', 'local_reportsdash');

        $buckets = [];
        foreach (transform::BUCKETS as $b) {
            $buckets[$b] = $s('bucket_' . $b);
        }
        $mform->addElement('select', 'bucket', $s('bucket'), $buckets);
        $mform->addHelpButton('bucket', 'bucket', 'local_reportsdash');

        $mform->addElement('textarea', 'series', $s('series'), ['rows' => 3, 'cols' => 50, 'class' => 'text-monospace']);
        $mform->setType('series', PARAM_RAW);
        $mform->addHelpButton('series', 'series', 'local_reportsdash');

        $mform->addElement('text', 'splitby', $s('splitby'));
        $mform->setType('splitby', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('splitby', 'splitby', 'local_reportsdash');

        $mform->addElement('select', 'sort', $s('sort'), [
            'none' => $s('sort_none'), 'label_asc' => $s('sort_label_asc'), 'label_desc' => $s('sort_label_desc'),
            'value_asc' => $s('sort_value_asc'), 'value_desc' => $s('sort_value_desc'),
        ]);
        $mform->addElement('text', 'limit', $s('limit'), ['size' => 5]);
        $mform->setType('limit', PARAM_INT);
        $mform->setDefault('limit', 0);
        $mform->addElement('advcheckbox', 'other', $s('groupother'));
        foreach (['dimension', 'bucket', 'series', 'splitby', 'sort', 'limit', 'other'] as $el) {
            $mform->hideIf($el, 'type', 'in', ['table', 'text']);
        }

        // KPI.
        $mform->addElement('header', 'kpiheader', $s('kpioptions'));
        $mform->addElement('text', 'kpicolumn', $s('kpicolumn'));
        $mform->setType('kpicolumn', PARAM_RAW_TRIMMED);
        $aggs = [];
        foreach (transform::AGGS as $a) {
            $aggs[$a] = $s('agg_' . $a);
        }
        $mform->addElement('select', 'kpiagg', $s('aggregation'), $aggs);
        $mform->addElement('select', 'kpiformat', $s('kpiformat'), [
            'number' => $s('format_number'), 'percent' => $s('format_percent'), 'duration' => $s('format_duration'),
        ]);
        $mform->addElement('text', 'kpidecimals', $s('decimals'), ['size' => 3]);
        $mform->setType('kpidecimals', PARAM_INT);
        $mform->setDefault('kpidecimals', 0);
        $mform->addElement('text', 'kpisuffix', $s('suffix'), ['size' => 10]);
        $mform->setType('kpisuffix', PARAM_TEXT);
        $mform->addElement('advcheckbox', 'kpicompare', $s('kpicompare'));
        $mform->addHelpButton('kpicompare', 'kpicompare', 'local_reportsdash');
        foreach (['kpicolumn', 'kpiagg', 'kpiformat', 'kpidecimals', 'kpisuffix', 'kpicompare'] as $el) {
            $mform->hideIf($el, 'type', 'neq', 'kpi');
        }

        // Text.
        $mform->addElement('header', 'textheader', $s('widget_text'));
        $mform->addElement('editor', 'text_editor', $s('widget_text'), ['rows' => 6], ['maxfiles' => 0]);
        $mform->setType('text_editor', PARAM_RAW);
        $mform->hideIf('text_editor', 'type', 'neq', 'text');

        // Size on the grid.
        $mform->addElement('header', 'sizeheader', $s('size'));
        $widths = [];
        for ($i = 1; $i <= 12; $i++) {
            $widths[$i] = $i . ' / 12';
        }
        $mform->addElement('select', 'w', $s('width'), $widths);
        $mform->setDefault('w', 6);
        $heights = [];
        for ($i = 1; $i <= 12; $i++) {
            $heights[$i] = $i;
        }
        $mform->addElement('select', 'h', $s('height'), $heights);
        $mform->setDefault('h', 4);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($data['type'] !== 'text' && empty($data['sourceid'])) {
            $errors['sourceid'] = get_string('required');
        }
        $columns = $this->_customdata['columns'] ?? [];
        // Columns are known only for the source the widget was saved with.
        if ($columns && (int)$data['sourceid'] === (int)($this->_customdata['columnsource'] ?? 0)) {
            $check = ['dimension' => $data['dimension'], 'splitby' => $data['splitby'], 'kpicolumn' => $data['kpicolumn']];
            foreach (self::parse_series((string)$data['series']) as $series) {
                if (!in_array($series['column'], $columns, true)) {
                    $errors['series'] = get_string('unknowncolumn', 'local_reportsdash', $series['column']);
                }
            }
            foreach ($check as $field => $value) {
                if ($value !== '' && !in_array($value, $columns, true)) {
                    $errors[$field] = get_string('unknowncolumn', 'local_reportsdash', $value);
                }
            }
        }
        return $errors;
    }

    /**
     * Parse the series textarea: one per line, "column[:agg[:label]]".
     *
     * @param string $text
     * @return array
     */
    public static function parse_series(string $text): array {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode(':', $line, 3));
            $out[] = [
                'column' => $parts[0],
                'agg' => isset($parts[1]) && in_array($parts[1], transform::AGGS, true) ? $parts[1] : 'none',
                'label' => $parts[2] ?? '',
            ];
        }
        return $out;
    }

    /**
     * Inverse of parse_series().
     *
     * @param array $series
     * @return string
     */
    public static function format_series(array $series): string {
        $lines = [];
        foreach ($series as $s) {
            $line = $s['column'] . ':' . ($s['agg'] ?? 'none');
            if (!empty($s['label'])) {
                $line .= ':' . $s['label'];
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }
}
