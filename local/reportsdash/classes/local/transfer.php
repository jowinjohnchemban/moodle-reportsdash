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

use local_reportsdash\local\builtin\registry;
use local_reportsdash\local\source\reportbuilder;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Dashboards as JSON: export to a file, import from a file or from a template shipped in presets/.
 *
 * The file holds the dashboard, its widgets (as widget editor settings, with their place on the grid)
 * and the sources they use. Audiences are not included: an imported dashboard is seen only by its
 * editors until an audience is chosen.
 *
 * On import each source is matched to an existing one the importer may use (same type and same
 * SQL, report or pre-built report); otherwise it is created, which needs the same permission as
 * creating it by hand. If any source can be neither found nor created, nothing is imported.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transfer {
    /** Format name in the file. */
    const FORMAT = 'local_reportsdash_dashboard';

    /** Format version. */
    const VERSION = 1;

    /** Widget settings kept in the file (widget editor field names). */
    const SETTINGS = ['charttype', 'showlegend', 'dimension', 'bucket', 'series', 'splitby', 'sort', 'limit', 'other',
        'kpicolumn', 'kpiagg', 'kpiformat', 'kpidecimals', 'kpisuffix', 'kpicompare', 'kpiicon', 'note'];

    /**
     * A dashboard as an array ready for json_encode.
     *
     * @param dashboard $dash
     * @return array
     */
    public static function export(dashboard $dash): array {
        $sources = [];
        $widgets = [];
        foreach ($dash->get_placed_widgets() as $placed) {
            /** @var widget $w */
            $w = $placed['widget'];
            $form = widget_editor::form_data($dash, $w);
            $item = [
                'type' => $w->get('type'),
                'title' => $w->get('title'),
                'source' => null,
                'settings' => array_intersect_key($form, array_flip(self::SETTINGS)),
                'position' => ['x' => $placed['x'], 'y' => $placed['y'], 'w' => $placed['w'], 'h' => $placed['h']],
            ];
            if ($w->get('type') === 'text') {
                $item['settings']['text'] = $form['text_editor']['text'];
            } else if ($w->get('sourceid')) {
                $key = 's' . $w->get('sourceid');
                if (!isset($sources[$key]) && source::record_exists($w->get('sourceid'))) {
                    $src = new source($w->get('sourceid'));
                    $sources[$key] = [
                        'key' => $key,
                        'id' => (int)$src->get('id'),
                        'name' => $src->get('name'),
                        'description' => (string)$src->get('description'),
                        'type' => $src->get('type'),
                        'config' => $src->get_json('config'),
                        'cachettl' => (int)$src->get('cachettl'),
                    ];
                    // Someone who may only use a shared source does not get to read its query.
                    if ($src->get('type') !== source::TYPE_BUILTIN && !access::can_view_source($src)) {
                        unset($sources[$key]['config']);
                    }
                }
                $item['source'] = $key;
            }
            $widgets[] = $item;
        }
        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported' => date('c'),
            'dashboard' => [
                'name' => $dash->get('name'),
                'description' => (string)$dash->get('description'),
                'descriptionformat' => (int)$dash->get('descriptionformat'),
                'filters' => $dash->get_json('filters'),
                'settings' => $dash->get_json('settings'),
            ],
            'sources' => array_values($sources),
            'widgets' => $widgets,
        ];
    }

    /**
     * Read and check a file's JSON.
     *
     * @param string $json
     * @return array
     */
    public static function parse(string $json): array {
        $data = json_decode($json, true);
        if (
            !is_array($data) || ($data['format'] ?? '') !== self::FORMAT || !isset($data['dashboard']['name'])
                || !is_array($data['widgets'] ?? null)
        ) {
            throw new \moodle_exception('importinvalid', 'local_reportsdash');
        }
        if ((int)($data['version'] ?? 0) > self::VERSION) {
            throw new \moodle_exception('importnewer', 'local_reportsdash');
        }
        return $data;
    }

    /**
     * Create a dashboard from parsed data.
     *
     * @param array $data From parse() or a template.
     * @param \context $context System or course context for the new dashboard.
     * @param string|null $name Name to use instead of the one in the file.
     * @return dashboard
     */
    public static function import(array $data, \context $context, ?string $name = null): dashboard {
        global $DB;
        if (!access::can_create_dashboard($context)) {
            throw new \required_capability_exception($context, 'local/reportsdash:manageowndashboards', 'nopermissions', '');
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $dash = self::create_from($data, $context, $name);
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
        return $dash;
    }

    /**
     * Create a dashboard from one of the plugin's own templates, without a user's permissions:
     * for the dashboards made on install. Only pre-built report sources are accepted.
     *
     * @param array $data From templates().
     * @param \context $context
     * @param string $name
     * @param int $ownerid
     * @return dashboard
     */
    public static function install(array $data, \context $context, string $name, int $ownerid): dashboard {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        try {
            $dash = self::create_from($data, $context, $name, $ownerid);
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();
        return $dash;
    }

    /**
     * Create the sources, the dashboard and its widgets. Runs inside a transaction.
     *
     * @param array $data
     * @param \context $context
     * @param string|null $name
     * @param int|null $trustedowner For install(): owner of the dashboard; sources are not permission-checked.
     * @return dashboard
     */
    protected static function create_from(
        array $data,
        \context $context,
        ?string $name,
        ?int $trustedowner = null
    ): dashboard {
        global $USER;
        $sourceids = [];
        foreach ($data['sources'] ?? [] as $spec) {
            if (!is_array($spec) || !isset($spec['key'])) {
                throw new \moodle_exception('importinvalid', 'local_reportsdash');
            }
            $sourceids[(string)$spec['key']] = $trustedowner === null ? self::resolve_source($spec)
                : self::builtin_source($spec);
        }

        $info = $data['dashboard'];
        $dash = new dashboard(0, (object)[
            'name' => clean_param(trim((string)($name ?? $info['name'])), PARAM_TEXT)
                ?: get_string('newdashboard', 'local_reportsdash'),
            'description' => isset($info['description']) ? (string)$info['description'] : '',
            'descriptionformat' => (int)($info['descriptionformat'] ?? FORMAT_HTML),
            'contextid' => $context->id,
            'ownerid' => $trustedowner ?? $USER->id,
        ]);
        $incourse = $context->contextlevel == CONTEXT_COURSE;
        $given = is_array($info['filters'] ?? null) ? $info['filters'] : ['daterange' => 1, 'course' => $incourse ? 0 : 1];
        $filters = [];
        foreach (dashboard::FILTERS as $f) {
            $filters[$f] = !empty($given[$f]) && !($f === 'course' && $incourse) ? 1 : 0;
        }
        $dash->set_json('filters', $filters);
        $settings = is_array($info['settings'] ?? null) ? array_filter($info['settings'], 'is_scalar') : [];
        if (isset($settings['theme']) && !in_array($settings['theme'], dashboard::THEMES, true)) {
            unset($settings['theme']);
        }
        $period = $settings['period'] ?? null;
        if ($period !== null && (!in_array($period, runner::PERIODS, true) || $period === 'custom')) {
            unset($settings['period']);
        }
        $dash->set_json('settings', $settings);
        $dash->create();

        $layout = [];
        foreach ($data['widgets'] as $item) {
            if (!is_array($item) || !in_array($item['type'] ?? '', widget::TYPES, true)) {
                throw new \moodle_exception('importinvalid', 'local_reportsdash');
            }
            $settings = is_array($item['settings'] ?? null) ? $item['settings'] : [];
            $form = array_intersect_key($settings, array_flip(self::SETTINGS));
            if (isset($settings['series']) && is_array($settings['series'])) {
                $form['series'] = \local_reportsdash\form\widget_form::format_series($settings['series']);
            }
            $form['text_editor'] = ['text' => (string)($settings['text'] ?? ''), 'format' => FORMAT_HTML];
            $sourceid = 0;
            if ($item['type'] !== 'text') {
                $key = (string)($item['source'] ?? '');
                if (!isset($sourceids[$key])) {
                    throw new \moodle_exception('importinvalid', 'local_reportsdash');
                }
                $sourceid = $sourceids[$key];
            }
            $w = new widget(0, (object)[
                'dashid' => $dash->get('id'),
                'type' => $item['type'],
                'title' => clean_param((string)($item['title'] ?? ''), PARAM_TEXT),
                'sourceid' => $sourceid,
            ]);
            $w->set_json('config', widget_editor::config_from_data((object)$form));
            $w->create();
            $layout[] = ['widgetid' => (int)$w->get('id')] + dashboard::clamp(is_array($item['position'] ?? null)
                ? $item['position'] : []);
        }
        $dash->set_json('layout', $layout);
        $dash->update();
        return $dash;
    }

    /**
     * The shared source of a pre-built report, made if there is none. For install(): no permission checks.
     *
     * @param array $spec
     * @return int Source id.
     */
    protected static function builtin_source(array $spec): int {
        $key = (string)($spec['config']['report'] ?? '');
        if (($spec['type'] ?? '') !== source::TYPE_BUILTIN || !registry::get($key)) {
            throw new \moodle_exception('importinvalid', 'local_reportsdash');
        }
        foreach (registry::sources_for($key) as $existing) {
            if ($existing->get('shared')) {
                return (int)$existing->get('id');
            }
        }
        return (int)registry::make_source($key)->get('id');
    }

    /**
     * Find a source the user may use that matches the file, or create one if allowed.
     *
     * @param array $spec
     * @return int Source id.
     */
    protected static function resolve_source(array $spec): int {
        global $USER;
        $type = (string)($spec['type'] ?? '');
        $config = is_array($spec['config'] ?? null) ? $spec['config'] : [];
        if (!in_array($type, source::TYPES, true)) {
            throw new \moodle_exception('importinvalid', 'local_reportsdash');
        }
        $name = clean_param((string)($spec['name'] ?? ''), PARAM_TEXT);
        if (!isset($spec['config'])) {
            // Exported without its query: only the same source on this site will do.
            $id = (int)($spec['id'] ?? 0);
            if ($id && source::record_exists($id)) {
                $existing = new source($id);
                if ($existing->get('type') === $type && access::can_use_source($existing)) {
                    return $id;
                }
            }
            throw new \moodle_exception('importsourcedenied', 'local_reportsdash', '', s($name));
        }
        // The fields that identify a source of each type.
        $identity = [
            source::TYPE_SQL => ['sql' => trim((string)($config['sql'] ?? ''))],
            source::TYPE_REPORTBUILDER => ['reportid' => (int)($config['reportid'] ?? 0)],
            source::TYPE_BUILTIN => ['report' => (string)($config['report'] ?? '')],
        ][$type];
        foreach (source::get_records(['type' => $type], 'shared', 'DESC') as $existing) {
            $theirs = $existing->get_json('config');
            $match = true;
            foreach ($identity as $field => $value) {
                $other = $theirs[$field] ?? null;
                $other = is_string($value) ? trim((string)$other) : (int)$other;
                $match = $match && $other === $value;
            }
            if ($match && access::can_use_source($existing)) {
                return (int)$existing->get('id');
            }
        }

        $record = new source(0, (object)['type' => $type]);
        if (!access::can_manage_source($record)) {
            throw new \moodle_exception('importsourcedenied', 'local_reportsdash', '', s($name));
        }
        if ($type === source::TYPE_REPORTBUILDER) {
            $options = reportbuilder::available() ? reportbuilder::report_options() : [];
            if (!isset($options[$identity['reportid']])) {
                throw new \moodle_exception('importreportmissing', 'local_reportsdash', '', s($name));
            }
        }
        if ($type === source::TYPE_BUILTIN) {
            $report = registry::get($identity['report']);
            if (!$report || !$report->is_available()) {
                throw new \moodle_exception('builtinunavailable', 'local_reportsdash');
            }
            $name = $name ?: $report->get_name();
        }
        $record->set('name', $name ?: get_string('sourcetype_' . $type, 'local_reportsdash'));
        $record->set('description', clean_param((string)($spec['description'] ?? ''), PARAM_TEXT));
        $record->set('ownerid', $USER->id);
        $record->set('shared', $type === source::TYPE_BUILTIN);
        $record->set('cachettl', max(0, (int)($spec['cachettl'] ?? 300)));
        $record->set_json('config', $identity);
        $record->create();
        return (int)$record->get('id');
    }

    /**
     * Templates shipped in presets/: key => [name, description, data].
     *
     * @param bool $incourse Only templates meant for a course, or only those meant for the site.
     * @return array
     */
    public static function templates(bool $incourse): array {
        global $CFG;
        $out = [];
        foreach (glob($CFG->dirroot . '/local/reportsdash/presets/*.json') as $file) {
            $key = basename($file, '.json');
            try {
                $data = self::parse(file_get_contents($file));
            } catch (\moodle_exception $e) {
                debugging("Template {$key} is invalid", DEBUG_DEVELOPER);
                continue;
            }
            $where = $data['template']['for'] ?? 'any';
            if ($where !== 'any' && ($where === 'course') !== $incourse) {
                continue;
            }
            $sm = get_string_manager();
            $out[$key] = [
                'name' => $sm->string_exists('template:' . $key, 'local_reportsdash')
                    ? get_string('template:' . $key, 'local_reportsdash') : $data['dashboard']['name'],
                'description' => $sm->string_exists('template:' . $key . '_desc', 'local_reportsdash')
                    ? get_string('template:' . $key . '_desc', 'local_reportsdash') : '',
                'data' => $data,
            ];
        }
        return $out;
    }
}
