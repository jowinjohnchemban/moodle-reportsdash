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

use local_reportsdash\local\dataset;
use local_reportsdash\local\sql\placeholders;
use local_reportsdash\local\sql\validator;

/**
 * Custom SQL source.
 *
 * The query is read through $DB->get_recordset_sql(), so on sites with a read replica
 * ($CFG->dboptions['readonly']) it runs on the replica.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sql extends base {
    /**
     * Final SQL and parameters.
     *
     * @param array $vars
     * @param array $filters
     * @return array [string $sql, array $params]
     */
    public function prepare(array $vars, array $filters): array {
        $sql = $this->sql_text($vars);
        $this->check_sql($sql);
        return (new placeholders($vars, $filters))->apply($sql);
    }

    /**
     * Query text with placeholders.
     *
     * @param array|null $vars Context values; null for the text used to list filters and variables.
     * @return string
     */
    protected function sql_text(?array $vars = null): string {
        return validator::strip_trailing_semicolon($this->record->get_sql());
    }

    /**
     * Refuse unsafe SQL written by a user.
     *
     * @param string $sql
     */
    protected function check_sql(string $sql): void {
        $errors = validator::validate($sql);
        if ($errors) {
            throw new \moodle_exception($errors[0]['key'], 'local_reportsdash', '', $errors[0]['a']);
        }
    }

    /**
     * Known column types (name => dataset::TYPE_*); other columns are inferred.
     *
     * @return array
     */
    protected function column_types(): array {
        return [];
    }

    /**
     * Cache key.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit
     * @return string
     */
    public function cache_key(array $vars, array $filters, int $limit): string {
        // NOW and ENDTIME change every second; round them so the cache is useful.
        $vars['now'] = isset($vars['now']) ? (int)floor($vars['now'] / 60) * 60 : 0;
        if (isset($vars['endtime'])) {
            $vars['endtime'] = (int)floor($vars['endtime'] / 60) * 60;
        }
        [$sql, $params] = $this->prepare($vars, $filters);
        return sha1(json_encode([$this->record->get('id'), $this->record->get('timemodified'), $sql, $params, $limit]));
    }

    /**
     * Run the query.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit
     * @return dataset
     */
    public function get_dataset(array $vars, array $filters, int $limit): dataset {
        global $DB;
        [$sql, $params] = $this->prepare($vars, $filters);
        $timelimit = (int)get_config('local_reportsdash', 'querytimelimit');
        if ($timelimit > 0) {
            \core_php_time_limit::raise($timelimit);
        }
        $rows = [];
        $truncated = false;
        try {
            $rs = $DB->get_recordset_sql($sql, $params, 0, $limit > 0 ? $limit + 1 : 0);
            foreach ($rs as $row) {
                if ($limit > 0 && count($rows) >= $limit) {
                    $truncated = true;
                    break;
                }
                $rows[] = $this->cast_row((array)$row);
            }
            $rs->close();
        } catch (\dml_exception $e) {
            throw new \moodle_exception('queryfailed', 'local_reportsdash', '', null, $e->getMessage() . ' ' . $e->debuginfo);
        }
        $types = $this->column_types();
        return dataset::from_rows($rows, $truncated, $rows ? array_intersect_key($types, $rows[0]) : $types);
    }

    /**
     * Turn the database's strings into numbers for columns of known numeric type.
     *
     * @param array $row
     * @return array
     */
    protected function cast_row(array $row): array {
        foreach ($this->column_types() as $name => $type) {
            if (!isset($row[$name]) || !is_numeric($row[$name])) {
                continue;
            }
            if ($type === dataset::TYPE_INT || $type === dataset::TYPE_TIMESTAMP) {
                $row[$name] = (int)round((float)$row[$name]);
            } else if ($type === dataset::TYPE_FLOAT) {
                $row[$name] = (float)$row[$name];
            }
        }
        return $row;
    }

    /**
     * Filters used.
     *
     * @return string[]
     */
    public function get_used_filters(): array {
        return placeholders::used_filters($this->sql_text());
    }

    /**
     * Uses a variable?
     *
     * @param string $var
     * @return bool
     */
    public function uses_variable(string $var): bool {
        return placeholders::uses($this->sql_text(), $var);
    }
}
