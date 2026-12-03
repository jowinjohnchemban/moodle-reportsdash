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

use local_reportsdash\local\builtin\registry;
use local_reportsdash\local\builtin\report;
use local_reportsdash\local\dataset;

/**
 * Pre-built report source. The query comes from the plugin, not from the user, so it is not run
 * through the SQL validator; placeholders, filters and caching work as for SQL sources.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builtin extends sql {
    /**
     * The report.
     *
     * @return report
     */
    public function get_report(): report {
        $report = registry::get($this->record->get_builtin());
        if (!$report) {
            throw new \moodle_exception('builtinmissing', 'local_reportsdash', '', $this->record->get_builtin());
        }
        return $report;
    }

    /**
     * Query text: limited to the course on course dashboards.
     *
     * @param array|null $vars
     * @return string
     */
    protected function sql_text(?array $vars = null): string {
        $incourse = $vars === null || (int)($vars['courseid'] ?? SITEID) !== (int)SITEID;
        return $this->get_report()->get_sql($incourse);
    }

    /**
     * Our own SQL needs no checking.
     *
     * @param string $sql
     */
    protected function check_sql(string $sql): void {
    }

    /**
     * Column types.
     *
     * @return array
     */
    protected function column_types(): array {
        return $this->get_report()->get_column_types();
    }

    /**
     * Run.
     *
     * @param array $vars
     * @param array $filters
     * @param int $limit
     * @return dataset
     */
    public function get_dataset(array $vars, array $filters, int $limit): dataset {
        if (!$this->get_report()->is_available()) {
            throw new \moodle_exception('builtinunavailable', 'local_reportsdash');
        }
        return parent::get_dataset($vars, $filters, $limit);
    }
}
