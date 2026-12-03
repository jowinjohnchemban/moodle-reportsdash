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
use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\widget;

/**
 * Create or edit a widget, in a modal on the dashboard (with live preview) or on edit_widget.php.
 *
 * The form finds its widget from the 'id' parameter, or its dashboard from 'dashid' for a new widget.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget_form extends \core_form\dynamic_form {
    /** @var array|null [dashboard, widget|null], loaded once. */
    protected $target = null;

    /**
     * The dashboard and widget this form edits.
     *
     * @return array [dashboard, widget|null]
     */
    protected function get_target(): array {
        if ($this->target === null) {
            $this->target = widget_editor::load(
                $this->optional_param('id', 0, PARAM_INT),
                $this->optional_param('dashid', 0, PARAM_INT)
            );
        }
        return $this->target;
    }

    /**
     * Shown in a modal (rather than on edit_widget.php)?
     *
     * @return bool
     */
    protected function in_modal(): bool {
        return $this->_ajaxformdata !== null || (defined('AJAX_SCRIPT') && AJAX_SCRIPT);
    }

    /**
     * Course used to sample a source's columns.
     *
     * @return int
     */
    protected function sample_courseid(): int {
        [$dash] = $this->get_target();
        return $dash->get_courseid() ?: SITEID;
    }


    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        [, $widget] = $this->get_target();
        $sources = widget_editor::sources_for($widget);
        $s = function ($key) {
            return get_string($key, 'local_reportsdash');
        };

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'dashid');
        $mform->setType('dashid', PARAM_INT);

        $mform->addElement('text', 'title', get_string('title', 'local_reportsdash'), ['size' => 50]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('textarea', 'note', get_string('widgetnote', 'local_reportsdash'), ['rows' => 2, 'cols' => 50]);
        $mform->setType('note', PARAM_TEXT);
        $mform->addHelpButton('note', 'widgetnote', 'local_reportsdash');

        $types = [];
        foreach (widget::TYPES as $t) {
            $types[$t] = $s('widget_' . $t);
        }
        $mform->addElement('select', 'type', $s('widgettype'), $types);

        $mform->addElement('select', 'sourceid', $s('source'), [0 => get_string('choosedots')] + $sources);
        $mform->hideIf('sourceid', 'type', 'eq', 'text');
        if (!$sources) {
            $mform->addElement('static', 'nosources', '', \html_writer::div($s('nosourcesavailable'), 'alert alert-warning'));
        }

        if ($this->in_modal()) {
            // Live preview and the source's columns, filled in by local_reportsdash/widget_editor.
            $mform->addElement('html', \html_writer::div(
                \html_writer::div('', 'rd-preview-columns small mb-2', ['data-region' => 'rd-columns']) .
                \html_writer::div('', 'rd-preview-body', ['data-region' => 'rd-preview']),
                'rd-preview local-reportsdash card card-body p-2 mb-3',
                ['aria-live' => 'polite', 'aria-label' => $s('preview')]
            ));
        } else {
            $sourceid = $this->optional_param('sourceid', $widget ? (int)$widget->get('sourceid') : 0, PARAM_INT);
            $columns = $sourceid ? array_column(widget_editor::columns_of($sourceid, $this->sample_courseid()), 'name') : [];
            if ($columns) {
                $mform->addElement(
                    'static',
                    'columnlist',
                    $s('availablecolumns'),
                    \html_writer::tag('code', s(implode(', ', $columns)))
                );
                $mform->hideIf('columnlist', 'type', 'eq', 'text');
            }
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
        $icons = ['auto' => $s('kpiicon_auto'), 'none' => get_string('none')];
        foreach (array_keys(widget::KPI_ICONS) as $icon) {
            $icons[$icon] = $s('kpiicon_' . $icon);
        }
        $mform->addElement('select', 'kpiicon', $s('kpiicon'), $icons);
        $mform->setDefault('kpiicon', 'auto');
        foreach (['kpicolumn', 'kpiagg', 'kpiformat', 'kpidecimals', 'kpisuffix', 'kpicompare', 'kpiicon'] as $el) {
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

        if (!$this->in_modal()) {
            $this->add_action_buttons(true, get_string('savechanges'));
        }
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
        if ($data['type'] === 'text') {
            return $errors;
        }
        [, $widget] = $this->get_target();
        if (empty($data['sourceid'])) {
            $errors['sourceid'] = get_string('required');
            return $errors;
        }
        if (!widget_editor::can_pick_source((int)$data['sourceid'], $widget)) {
            $errors['sourceid'] = get_string('invalidsource', 'local_reportsdash');
            return $errors;
        }
        // Check column names against a sample of the chosen source (skipped when it returns no rows).
        $columns = array_column(widget_editor::columns_of((int)$data['sourceid'], $this->sample_courseid()), 'name');
        if ($columns) {
            // Fields hidden for the chosen widget type are not sent by the browser.
            $check = ['dimension', 'splitby', 'kpicolumn'];
            foreach (self::parse_series((string)($data['series'] ?? '')) as $series) {
                if (!in_array($series['column'], $columns, true)) {
                    $errors['series'] = get_string('unknowncolumn', 'local_reportsdash', $series['column']);
                }
            }
            foreach ($check as $field) {
                $value = trim((string)($data[$field] ?? ''));
                if ($value !== '' && !in_array($value, $columns, true)) {
                    $errors[$field] = get_string('unknowncolumn', 'local_reportsdash', $value);
                }
            }
        }
        return $errors;
    }

    /**
     * Context of the dashboard.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        [$dash] = $this->get_target();
        return $dash->get_context();
    }

    /**
     * Only dashboard editors.
     */
    protected function check_access_for_dynamic_submission(): void {
        [$dash] = $this->get_target();
        widget_editor::require_edit($dash);
    }

    /**
     * Save.
     *
     * @return array ['id' => widget id]
     */
    public function process_dynamic_submission() {
        [$dash, $widget] = $this->get_target();
        $saved = widget_editor::save($dash, $widget, $this->get_data());
        return ['id' => (int)$saved->get('id')];
    }

    /**
     * Load the widget's values.
     */
    public function set_data_for_dynamic_submission(): void {
        [$dash, $widget] = $this->get_target();
        $this->set_data(widget_editor::form_data($dash, $widget));
    }

    /**
     * Page with the same form, for people without JavaScript.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        [$dash, $widget] = $this->get_target();
        return new \moodle_url(
            '/local/reportsdash/edit_widget.php',
            $widget ? ['id' => $widget->get('id')] : ['dashid' => $dash->get('id')]
        );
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
