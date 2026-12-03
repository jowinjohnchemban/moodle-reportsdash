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
 * Active users, actions and hours spent per day, from the activity summary.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class daily_activity extends report {
    /**
     * Group.
     *
     * @return string
     */
    public function get_group(): string {
        return 'activity';
    }

    /**
     * Query.
     *
     * @param bool $incourse
     * @return string
     */
    public function get_sql(bool $incourse): string {
        return "SELECT s.day, COUNT(DISTINCT s.userid) AS active_users, SUM(s.events) AS actions,
                       ROUND(SUM(s.timespent) / 3600.0, 1) AS hours
                  FROM {local_reportsdash_stat_daily} s
                  JOIN {user} u ON u.id = s.userid AND u.deleted = 0 AND u.username <> 'guest'
                 WHERE 1 = 1" . self::course_scope('s.courseid', $incourse) . self::date_scope('s.day') . "
              GROUP BY s.day
              ORDER BY s.day";
    }

    /**
     * Column types.
     *
     * @return array
     */
    public function get_column_types(): array {
        return [
            'day' => dataset::TYPE_TIMESTAMP,
            'active_users' => dataset::TYPE_INT,
            'actions' => dataset::TYPE_INT,
            'hours' => dataset::TYPE_FLOAT,
        ];
    }

    /**
     * Needs the activity summary, which needs the standard log.
     *
     * @return bool
     */
    public function is_available(): bool {
        return \local_reportsdash\local\stats::available();
    }

    /**
     * Reads the activity summary.
     *
     * @return bool
     */
    public function uses_summary(): bool {
        return true;
    }
}
