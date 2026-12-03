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
 * Estimated time each user spent per course, from the activity summary.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class time_spent extends report {
    /**
     * Group.
     *
     * @return string
     */
    public function get_group(): string {
        return 'learners';
    }

    /**
     * Query.
     *
     * @param bool $incourse
     * @return string
     */
    public function get_sql(bool $incourse): string {
        $learner = self::fullname('u');
        return "SELECT {$learner} AS learner, c.shortname AS course, ROUND(SUM(s.timespent) / 3600.0, 2) AS hours,
                       SUM(s.events) AS actions, MAX(s.day) AS last_active
                  FROM {local_reportsdash_stat_daily} s
                  JOIN {course} c ON c.id = s.courseid
                  JOIN {user} u ON u.id = s.userid AND u.deleted = 0 AND u.username <> 'guest'
                 WHERE c.id <> %%SITEID%%" . self::course_scope('c.id', $incourse) . self::date_scope('s.day') . "
              GROUP BY u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                       u.alternatename, c.id, c.shortname
              ORDER BY SUM(s.timespent) DESC";
    }

    /**
     * Column types.
     *
     * @return array
     */
    public function get_column_types(): array {
        return [
            'learner' => dataset::TYPE_TEXT,
            'course' => dataset::TYPE_TEXT,
            'hours' => dataset::TYPE_FLOAT,
            'actions' => dataset::TYPE_INT,
            'last_active' => dataset::TYPE_TIMESTAMP,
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
