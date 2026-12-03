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

namespace local_reportsdash\local\source;

use core_reportbuilder\local\models\report;
use core_reportbuilder\local\report\column;
use local_reportsdash\local\dataset;

/**
 * A custom report made with Moodle's Report builder (Site administration > Reports > Report builder).
 *
 * Rows are read with the report's own SQL: its columns, aggregation, conditions and sorting, and the
 * viewer's own filter values. Number, date and yes/no columns keep their raw values so they can be
 * charted and grouped by date; other columns are the formatted text the report shows.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reportbuilder extends base {
    /**
     * Is Report builder available on this site?
     *
     * @return bool
     */
    public static function available(): bool {
        return class_exists('\core_reportbuilder\table\custom_report_table_view')
            && (!isset($GLOBALS['CFG']->enablecustomreports) || !empty($GLOBALS['CFG']->enablecustomreports));
    }

    /**
     * Custom reports the current user can view, for the source form.
     *
     * @return array id => name
     */
    public static function report_options(): array {
        if (!self::available()) {
            return [];
        }
        $options = [];
        foreach (report::get_records(['type' => \core_reportbuilder\local\report\base::TYPE_CUSTOM_REPORT], 'name') as $r) {
            if (\core_reportbuilder\permission::can_view_report($r)) {
                $options[$r->get('id')] = $r->get_formatted_name();
            }
        }
        return $options;
    }

    /**
     * Id of the wrapped report.
     *
     * @return int
     */
    protected function reportid(): int {
        $config = $this->record->get_json('config');
        return (int)($config['reportid'] ?? 0);
    }

    /**
     * The wrapped report, or an exception if it was deleted.
     *
     * @return report
     */
    protected function get_report(): report {
        $id = $this->reportid();
        if (!self::available() || !$id || !report::record_exists($id)) {
            throw new \moodle_exception('reportmissing', 'local_reportsdash');
        }
        return new report($id);
    }

    /**
     * Cache key. Report builder filters are stored per user, and conditions can use "current user",
     * so results are never shared between users.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit
     * @return string
     */
    public function cache_key(array $vars, array $filters, int $limit): string {
        $report = $this->get_report();
        return sha1(json_encode(['rb', $this->record->get('id'), $this->record->get('timemodified'), $report->get('id'),
            $report->get('timemodified'), (int)($vars['userid'] ?? 0), $limit]));
    }

    /**
     * Read the report's rows.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit
     * @return dataset
     */
    public function get_dataset(array $vars, array $filters, int $limit): dataset {
        global $DB;
        $report = $this->get_report();
        $table = reportbuilder_table::create((int)$report->get('id'));
        [$sql, $params] = $table->get_dataset_sql();
        if ($sql === '') {
            return dataset::from_rows([]);
        }

        // Column name => [column, raw field alias or null].
        $columns = [];
        $types = [];
        foreach ($table->get_report_columns() as $column) {
            $name = $this->unique_name($table->get_column_heading($column), $columns);
            $columns[$name] = [$column, $this->raw_alias($column)];
            $types[$name] = $this->type_of($column);
        }

        $timelimit = (int)get_config('local_reportsdash', 'querytimelimit');
        if ($timelimit > 0) {
            \core_php_time_limit::raise($timelimit);
        }
        $rows = [];
        $truncated = false;
        try {
            $rs = $DB->get_recordset_sql($sql, $params, 0, $limit > 0 ? $limit + 1 : 0);
            foreach ($rs as $record) {
                if ($limit > 0 && count($rows) >= $limit) {
                    $truncated = true;
                    break;
                }
                $raw = (array)$record;
                $row = [];
                foreach ($columns as $name => [$column, $alias]) {
                    $row[$name] = $this->value($column, $alias, $types[$name], $raw);
                }
                $rows[] = $row;
            }
            $rs->close();
        } catch (\dml_exception $e) {
            throw new \moodle_exception('queryfailed', 'local_reportsdash', '', null, $e->getMessage() . ' ' . $e->debuginfo);
        }
        return dataset::from_rows($rows, $truncated, array_filter($types));
    }

    /**
     * Column type for the dataset, or null to infer it from the values.
     *
     * @param column $column
     * @return string|null
     */
    protected function type_of(column $column): ?string {
        $aggregation = $column->get_aggregation();
        if (!empty($aggregation)) {
            // Count, sum, average... change the type; infer it from the values.
            return null;
        }
        switch ($column->get_type()) {
            case column::TYPE_TIMESTAMP:
                return dataset::TYPE_TIMESTAMP;
            case column::TYPE_INTEGER:
            case column::TYPE_BOOLEAN:
                return dataset::TYPE_INT;
            case column::TYPE_FLOAT:
                return dataset::TYPE_FLOAT;
        }
        return dataset::TYPE_TEXT;
    }

    /**
     * Alias of the column's first selected field, holding its raw value.
     *
     * @param column $column
     * @return string|null
     */
    protected function raw_alias(column $column): ?string {
        $fields = $column->get_fields();
        if ($fields && preg_match('/\sAS\s+([a-z0-9_]+)\s*$/i', (string)reset($fields), $m)) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * Value of one cell: raw for numbers and dates, else the report's formatted text without HTML.
     *
     * @param column $column
     * @param string|null $alias
     * @param string|null $type
     * @param array $raw The database row.
     * @return mixed
     */
    protected function value(column $column, ?string $alias, ?string $type, array $raw) {
        $rawvalue = $alias !== null && array_key_exists($alias, $raw) ? $raw[$alias] : null;
        if (
            $type === dataset::TYPE_TIMESTAMP || $type === dataset::TYPE_INT || $type === dataset::TYPE_FLOAT
                || ($type === null && is_numeric($rawvalue))
        ) {
            if ($rawvalue === null || $rawvalue === '') {
                return null;
            }
            return is_numeric($rawvalue) ? $rawvalue + 0 : null;
        }
        $formatted = $column->format_value($raw);
        if ($formatted === null) {
            return null;
        }
        if (is_bool($formatted)) {
            return (int)$formatted;
        }
        if (!is_scalar($formatted)) {
            return null;
        }
        return trim(html_entity_decode(strip_tags((string)$formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * A column name not used yet ("Name", "Name (2)").
     *
     * @param string $name
     * @param array $taken
     * @return string
     */
    protected function unique_name(string $name, array $taken): string {
        $name = trim(strip_tags($name)) ?: 'column';
        $candidate = $name;
        for ($i = 2; isset($taken[$candidate]); $i++) {
            $candidate = "{$name} ({$i})";
        }
        return $candidate;
    }

    /**
     * Dashboard filters do not apply: the report has its own conditions and filters.
     *
     * @return string[]
     */
    public function get_used_filters(): array {
        return [];
    }

    /**
     * Results depend on the viewer (filters and "current user" conditions).
     *
     * @param string $var
     * @return bool
     */
    public function uses_variable(string $var): bool {
        return strtoupper($var) === 'USERID';
    }
}
