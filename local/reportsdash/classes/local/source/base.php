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
use local_reportsdash\persistent\source as source_record;

/**
 * Base class for source types: custom SQL, Report builder reports and pre-built reports.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /** @var source_record */
    protected $record;

    /**
     * Constructor.
     *
     * @param source_record $record
     */
    public function __construct(source_record $record) {
        $this->record = $record;
    }

    /**
     * Source implementation for a record.
     *
     * @param source_record $record
     * @return base
     */
    public static function create(source_record $record): base {
        switch ($record->get('type')) {
            case source_record::TYPE_SQL:
                return new sql($record);
            case source_record::TYPE_REPORTBUILDER:
                return new reportbuilder($record);
            case source_record::TYPE_BUILTIN:
                return new builtin($record);
        }
        throw new \coding_exception('Unknown source type: ' . $record->get('type'));
    }

    /**
     * The stored record.
     *
     * @return source_record
     */
    public function get_record(): source_record {
        return $this->record;
    }

    /**
     * A key that changes whenever the result could change: the final query and its parameters.
     * Two users get the same key only when they would get identical rows.
     *
     * @param array $vars Context values (courseid, userid, ...).
     * @param array $filters Filter values.
     * @param int $limit Row cap.
     * @return string
     */
    abstract public function cache_key(array $vars, array $filters, int $limit): string;

    /**
     * Run the source.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit Row cap.
     * @return dataset
     */
    abstract public function get_dataset(array $vars, array $filters, int $limit): dataset;

    /**
     * Upper-case names of the filters the source responds to (COURSES, DATERANGE, ...).
     *
     * @return string[]
     */
    abstract public function get_used_filters(): array;

    /**
     * Does the result depend on who is viewing or where (USERID, COURSEID...)?
     *
     * @param string $var Upper-case variable name.
     * @return bool
     */
    abstract public function uses_variable(string $var): bool;
}
