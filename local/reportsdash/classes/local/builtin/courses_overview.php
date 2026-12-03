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
 * Every course with its category, start date, visibility and number of active enrolled users.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courses_overview extends report {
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
        return "SELECT c.shortname AS course, c.fullname AS course_name, cat.name AS category, c.startdate AS start_date,
                       c.visible,
                       (SELECT COUNT(DISTINCT ue.userid) FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE e.courseid = c.id AND ue.status = 0 AND e.status = 0) AS enrolled
                  FROM {course} c
             LEFT JOIN {course_categories} cat ON cat.id = c.category
                 WHERE c.id <> %%SITEID%%" . self::course_scope('c.id', $incourse) . "
              ORDER BY cat.name, c.sortorder";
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
            'category' => dataset::TYPE_TEXT,
            'start_date' => dataset::TYPE_TIMESTAMP,
            'visible' => dataset::TYPE_INT,
            'enrolled' => dataset::TYPE_INT,
        ];
    }
}
