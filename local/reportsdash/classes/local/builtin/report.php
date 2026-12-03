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

namespace local_reportsdash\local\builtin;

use local_reportsdash\local\dataset;

/**
 * A pre-built report: a query written for every supported database, so nobody has to write SQL.
 *
 * Queries use the same placeholders as SQL sources. On a course dashboard they are limited to that
 * course; elsewhere the course filter applies. Dates come back as timestamps of the day (server
 * timezone), so widgets can group them by day, week, month or year.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class report {
    /**
     * Short key, stored in the source's config. The class name by default.
     *
     * @return string
     */
    public static function key(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('builtin:' . static::key(), 'local_reportsdash');
    }

    /**
     * What the report shows.
     *
     * @return string
     */
    public function get_description(): string {
        return get_string('builtin:' . static::key() . '_desc', 'local_reportsdash');
    }

    /**
     * Whether the report reads the nightly activity summary (and is empty until it is made).
     *
     * @return bool
     */
    public function uses_summary(): bool {
        return false;
    }

    /**
     * Group shown in lists: activity, courses, learners or users.
     *
     * @return string
     */
    abstract public function get_group(): string;

    /**
     * Query with placeholders.
     *
     * @param bool $incourse Limit to the dashboard's course (%%COURSEID%%).
     * @return string
     */
    abstract public function get_sql(bool $incourse): string;

    /**
     * Column types (name => dataset::TYPE_*).
     *
     * @return array
     */
    abstract public function get_column_types(): array;

    /**
     * Can the report run on this site (e.g. the standard log is installed)?
     *
     * @return bool
     */
    public function is_available(): bool {
        return true;
    }

    /**
     * Expression for the start of the day of a timestamp column, in the server timezone's current offset.
     *
     * @param string $column
     * @return string
     */
    protected static function day_expr(string $column): string {
        $offset = (new \DateTime('now', \core_date::get_server_timezone_object()))->getOffset();
        return "(FLOOR(({$column} + {$offset}) / 86400) * 86400 - {$offset})";
    }

    /**
     * Conditions for the course: the dashboard's course, and the course filter.
     *
     * @param string $column
     * @param bool $incourse
     * @return string
     */
    protected static function course_scope(string $column, bool $incourse): string {
        return ($incourse ? " AND {$column} = %%COURSEID%%" : '') . " %%FILTER_COURSES:{$column}%%";
    }

    /**
     * Conditions for the date range filter.
     *
     * @param string $column
     * @return string
     */
    protected static function date_scope(string $column): string {
        return " %%FILTER_STARTTIME:{$column}%% %%FILTER_ENDTIME:{$column}%%";
    }

    /**
     * Full name of a user in the site's format.
     *
     * @param string $alias Table alias of {user}.
     * @return string
     */
    protected static function fullname(string $alias): string {
        global $DB;
        return $DB->sql_fullname("{$alias}.firstname", "{$alias}.lastname");
    }
}
