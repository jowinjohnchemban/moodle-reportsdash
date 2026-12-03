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

use core_reportbuilder\local\report\column;

/**
 * Core's custom report table, opened up so its final query and its columns can be read.
 *
 * The table builds the same SQL as the report's own page, with the report's conditions and the
 * viewer's filter values, so the rows match what the viewer would see in the report.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reportbuilder_table extends \core_reportbuilder\table\custom_report_table_view {
    /**
     * Final SQL (with the report's sorting) and its parameters. Empty SQL when the report has no columns.
     *
     * @return array [string $sql, array $params]
     */
    public function get_dataset_sql(): array {
        if (!$this->report->get_active_columns()) {
            return ['', []];
        }
        $this->setup();
        return [$this->get_table_sql(), $this->sql->params];
    }

    /**
     * Report columns in order.
     *
     * @return column[]
     */
    public function get_report_columns(): array {
        return array_values($this->report->get_active_columns());
    }

    /**
     * Heading of a column as the report shows it.
     *
     * @param column $column
     * @return string
     */
    public function get_column_heading(column $column): string {
        $heading = $column->get_persistent()->get_formatted_heading($this->report->get_context());
        return $heading !== '' ? $heading : $column->get_title();
    }
}
