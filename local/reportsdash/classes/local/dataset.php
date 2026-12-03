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

/**
 * Tabular result of a source: typed columns plus rows.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dataset {
    /** Column types. */
    const TYPE_TEXT = 'text';
    /** Integer. */
    const TYPE_INT = 'int';
    /** Float. */
    const TYPE_FLOAT = 'float';
    /** Unix timestamp. */
    const TYPE_TIMESTAMP = 'timestamp';

    /** @var array[] List of ['name' => string, 'type' => string]. */
    public $columns = [];

    /** @var array[] List of rows, each an associative array keyed by column name. */
    public $rows = [];

    /** @var bool True when the row cap cut the result short. */
    public $truncated = false;

    /**
     * Build from rows; column types are inferred unless given.
     *
     * @param array $rows Associative arrays or objects.
     * @param bool $truncated
     * @param array $types Column name => known type (TYPE_*); other columns are inferred.
     * @return dataset
     */
    public static function from_rows(array $rows, bool $truncated = false, array $types = []): dataset {
        $ds = new self();
        $ds->truncated = $truncated;
        foreach ($rows as $row) {
            $ds->rows[] = (array)$row;
        }
        $names = $ds->rows ? array_keys($ds->rows[0]) : array_keys($types);
        foreach ($names as $name) {
            $type = $types[$name] ?? self::infer_type((string)$name, array_column($ds->rows, $name));
            $ds->columns[] = ['name' => (string)$name, 'type' => $type];
        }
        return $ds;
    }

    /**
     * Guess a column's type from its name and values.
     *
     * Integer columns whose name looks like a time (time*, *date, timecreated...) and whose values
     * fall in a plausible range are treated as timestamps.
     *
     * @param string $name
     * @param array $values
     * @return string
     */
    public static function infer_type(string $name, array $values): string {
        $isint = true;
        $isnum = true;
        $seen = 0;
        foreach ($values as $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $seen++;
            if (!is_numeric($v)) {
                $isint = $isnum = false;
                break;
            }
            if ((string)(int)$v !== (string)$v && !(is_float($v) && floor($v) == $v)) {
                $isint = false;
            }
        }
        if (!$seen || !$isnum) {
            return self::TYPE_TEXT;
        }
        if ($isint) {
            if (preg_match('/(^time|date$|^date|time$|timestamp|lastaccess|firstaccess|lastlogin)/i', $name)) {
                $min = min(array_filter($values, 'is_numeric'));
                if ($min == 0 || $min > 100000000) {
                    return self::TYPE_TIMESTAMP;
                }
            }
            return self::TYPE_INT;
        }
        return self::TYPE_FLOAT;
    }

    /**
     * Type of a column.
     *
     * @param string $name
     * @return string|null Null when the column does not exist.
     */
    public function type_of(string $name): ?string {
        foreach ($this->columns as $col) {
            if ($col['name'] === $name) {
                return $col['type'];
            }
        }
        return null;
    }

    /**
     * Column names.
     *
     * @return string[]
     */
    public function column_names(): array {
        return array_column($this->columns, 'name');
    }
}
