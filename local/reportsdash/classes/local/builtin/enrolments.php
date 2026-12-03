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
 * New enrolments per day, course and enrolment method.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrolments extends report {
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
        $day = self::day_expr('ue.timecreated');
        return "SELECT q.day, q.course, q.method, COUNT(1) AS enrolments
                  FROM (SELECT {$day} AS day, c.shortname AS course, e.enrol AS method
                          FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                          JOIN {course} c ON c.id = e.courseid
                         WHERE c.id <> %%SITEID%%" . self::course_scope('c.id', $incourse) .
                               self::date_scope('ue.timecreated') . "
                       ) q
              GROUP BY q.day, q.course, q.method
              ORDER BY q.day";
    }

    /**
     * Column types.
     *
     * @return array
     */
    public function get_column_types(): array {
        return [
            'day' => dataset::TYPE_TIMESTAMP,
            'course' => dataset::TYPE_TEXT,
            'method' => dataset::TYPE_TEXT,
            'enrolments' => dataset::TYPE_INT,
        ];
    }
}
