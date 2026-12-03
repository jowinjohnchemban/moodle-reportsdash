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
 * Completion per course: active enrolled users, how many completed the course, and the rate.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_completion extends report {
    /**
     * Group.
     *
     * @return string
     */
    public function get_group(): string {
        return 'courses';
    }

    /**
     * Query.
     *
     * @param bool $incourse
     * @return string
     */
    public function get_sql(bool $incourse): string {
        return "SELECT q.course, q.course_name, q.enrolled, q.completed,
                       ROUND(100.0 * q.completed / q.enrolled, 1) AS completion_rate
                  FROM (SELECT c.shortname AS course, c.fullname AS course_name, COUNT(DISTINCT ue.userid) AS enrolled,
                               COUNT(DISTINCT cc.userid) AS completed
                          FROM {course} c
                          JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                          JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.status = 0
                     LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = ue.userid
                               AND cc.timecompleted IS NOT NULL
                         WHERE c.id <> %%SITEID%% AND c.enablecompletion = 1" . self::course_scope('c.id', $incourse) . "
                      GROUP BY c.id, c.shortname, c.fullname) q
              ORDER BY q.course";
    }

    /**
     * Column types.
     *
     * @return array
     */
    public function get_column_types(): array {
        return [
            'course' => dataset::TYPE_TEXT,
            'course_name' => dataset::TYPE_TEXT,
            'enrolled' => dataset::TYPE_INT,
            'completed' => dataset::TYPE_INT,
            'completion_rate' => dataset::TYPE_FLOAT,
        ];
    }
}
