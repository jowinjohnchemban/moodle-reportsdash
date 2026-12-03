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

namespace local_reportsdash\local\sql;

/**
 * Turns %%PLACEHOLDERS%% into named query parameters. Values never go into the SQL text.
 *
 * Supported, in the style of Configurable Reports:
 *  - %%COURSEID%%, %%USERID%%, %%CATEGORYID%%, %%SITEID%%, %%STARTTIME%%, %%ENDTIME%%, %%NOW%%,
 *    %%WWWROOT%% (a value, e.g. CONCAT(%%WWWROOT%%, '/course/view.php?id=', c.id)).
 *  - %%FILTER_<NAME>:<column>[:<operator>]%% becomes " AND <column> <op> :param" when the filter
 *    <name> has a value, and nothing otherwise. Operators: = <> < <= > >= LIKE. Default "=".
 *    Built-in names: COURSES, CATEGORIES, USERS, COHORTS, STARTTIME (default >=), ENDTIME (default <=).
 *    Any other name is a text filter passed through from the request.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class placeholders {
    /** @var string[] Filters whose values are integers. */
    const INT_FILTERS = ['COURSES', 'CATEGORIES', 'USERS', 'COHORTS', 'STARTTIME', 'ENDTIME'];

    /** @var string[] Allowed operators for %%FILTER_..%%. */
    const OPERATORS = ['=', '<>', '<', '<=', '>', '>=', 'LIKE'];

    /** @var int Counter so that parameter names are unique within one query. */
    protected $counter = 0;

    /** @var array Named parameters built so far. */
    protected $params = [];

    /** @var array Context values: courseid, userid, categoryid, siteid, starttime, endtime, now, wwwroot. */
    protected $vars;

    /** @var array Filter values keyed by upper-case filter name. */
    protected $filters;

    /**
     * Constructor.
     *
     * @param array $vars Context values (see class doc). Missing values default to 0.
     * @param array $filters Filter values keyed by name (case-insensitive). Empty values are ignored.
     */
    public function __construct(array $vars, array $filters = []) {
        $this->vars = $vars;
        $this->filters = [];
        foreach ($filters as $name => $value) {
            if ($value === null || $value === '' || (is_array($value) && !$value)) {
                continue;
            }
            $this->filters[strtoupper($name)] = $value;
        }
    }

    /**
     * Replace placeholders.
     *
     * @param string $sql
     * @return array [string $sql, array $params]
     */
    public function apply(string $sql): array {
        $this->counter = 0;
        $this->params = [];
        $sql = preg_replace_callback('/%%([A-Z_]+)(?::([^%]*))?%%/', function ($m) {
            $name = $m[1];
            $arg = isset($m[2]) ? $m[2] : null;
            if (strpos($name, 'FILTER_') === 0) {
                return $this->filter_clause(substr($name, 7), (string)$arg);
            }
            return $this->variable($name, $m[0]);
        }, $sql);
        return [$sql, $this->params];
    }

    /**
     * Names of the filters a query uses, so a page can show only those inputs.
     *
     * @param string $sql
     * @return string[] Upper-case filter names.
     */
    public static function used_filters(string $sql): array {
        preg_match_all('/%%FILTER_([A-Z_]+)(?::[^%]*)?%%/', $sql, $m);
        $names = array_values(array_unique($m[1]));
        if (preg_match('/%%(STARTTIME|ENDTIME)%%/', $sql)) {
            $names[] = 'DATERANGE';
        }
        return $names;
    }

    /**
     * Does the query depend on a context variable, e.g. COURSEID?
     *
     * @param string $sql
     * @param string $name
     * @return bool
     */
    public static function uses(string $sql, string $name): bool {
        return strpos($sql, '%%' . strtoupper($name) . '%%') !== false;
    }

    /**
     * Add a named parameter and return its placeholder.
     *
     * @param mixed $value
     * @return string
     */
    protected function param($value): string {
        $name = 'rdp' . (++$this->counter);
        $this->params[$name] = $value;
        return ':' . $name;
    }

    /**
     * Replace a context variable.
     *
     * @param string $name
     * @param string $original Text to leave in place when the name is unknown.
     * @return string
     */
    protected function variable(string $name, string $original): string {
        $map = [
            'COURSEID' => 'courseid', 'USERID' => 'userid', 'CATEGORYID' => 'categoryid', 'SITEID' => 'siteid',
            'STARTTIME' => 'starttime', 'ENDTIME' => 'endtime', 'NOW' => 'now',
        ];
        if (isset($map[$name])) {
            $value = isset($this->vars[$map[$name]]) ? (int)$this->vars[$map[$name]] : 0;
            // Prefer the filter value for the time range when one was given.
            if (($name === 'STARTTIME' || $name === 'ENDTIME') && isset($this->filters[$name])) {
                $value = (int)$this->filters[$name];
            }
            return $this->param($value);
        }
        if ($name === 'WWWROOT') {
            return $this->param(isset($this->vars['wwwroot']) ? (string)$this->vars['wwwroot'] : '');
        }
        return $original;
    }

    /**
     * Build the optional clause for %%FILTER_NAME:column[:op]%%.
     *
     * @param string $name
     * @param string $arg "column" or "column:op"
     * @return string
     */
    protected function filter_clause(string $name, string $arg): string {
        if (!isset($this->filters[$name])) {
            return '';
        }
        $parts = explode(':', $arg, 2);
        $column = trim($parts[0]);
        if (!preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $column)) {
            throw new \invalid_parameter_exception('Invalid column in %%FILTER_' . $name . '%%: ' . $column);
        }
        $default = $name === 'STARTTIME' ? '>=' : ($name === 'ENDTIME' ? '<=' : '=');
        $op = isset($parts[1]) && trim($parts[1]) !== '' ? strtoupper(trim($parts[1])) : $default;
        if (!in_array($op, self::OPERATORS, true)) {
            throw new \invalid_parameter_exception('Invalid operator in %%FILTER_' . $name . '%%: ' . $op);
        }

        $value = $this->filters[$name];
        $isint = in_array($name, self::INT_FILTERS, true);
        if (is_array($value)) {
            $value = array_values($value);
            if ($op !== '=' && $op !== '<>') {
                $value = reset($value);
            } else {
                $holders = [];
                foreach ($value as $v) {
                    $holders[] = $this->param($isint ? (int)$v : (string)$v);
                }
                return ' AND ' . $column . ($op === '=' ? ' IN (' : ' NOT IN (') . implode(', ', $holders) . ')';
            }
        }
        $value = $isint ? (int)$value : (string)$value;
        if ($op === 'LIKE') {
            $value = '%' . $value . '%';
        }
        return ' AND ' . $column . ' ' . $op . ' ' . $this->param($value);
    }
}
