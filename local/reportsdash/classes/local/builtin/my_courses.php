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
 * The viewer's own courses: activity completion, the course grade they may see, and last access.
 * Each viewer sees only their own data.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class my_courses extends report {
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
        return "SELECT q.course, q.course_name, q.completed, q.activities,
                       CASE WHEN q.activities > 0 THEN ROUND(100.0 * q.completed / q.activities, 0) ELSE 0 END AS progress,
                       q.grade, q.last_access
                  FROM (SELECT c.shortname AS course, c.fullname AS course_name, ula.timeaccess AS last_access,
                               CASE WHEN gg.finalgrade IS NOT NULL AND gi.grademax > gi.grademin
                                    THEN ROUND(100.0 * (gg.finalgrade - gi.grademin) / (gi.grademax - gi.grademin), 1)
                                    ELSE NULL END AS grade,
                               (SELECT COUNT(1) FROM {course_modules} cm
                                 WHERE cm.course = c.id AND cm.completion > 0 AND cm.deletioninprogress = 0) AS activities,
                               (SELECT COUNT(1) FROM {course_modules_completion} cmc
                                  JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                                 WHERE cm.course = c.id AND cm.completion > 0 AND cm.deletioninprogress = 0
                                       AND cmc.userid = u.id AND cmc.completionstate IN (1, 2)) AS completed
                          FROM {course} c
                          JOIN {user} u ON u.id = %%USERID%%
                     LEFT JOIN {user_lastaccess} ula ON ula.courseid = c.id AND ula.userid = u.id
                     LEFT JOIN {grade_items} gi ON gi.courseid = c.id AND gi.itemtype = 'course'
                               AND (gi.hidden = 0 OR (gi.hidden > 1 AND gi.hidden < %%NOW%%))
                     LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = u.id
                               AND (gg.hidden = 0 OR (gg.hidden > 1 AND gg.hidden < %%NOW%%))
                         WHERE c.id <> %%SITEID%% AND c.visible = 1" . self::course_scope('c.id', $incourse) . "
                               AND EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                            WHERE e.courseid = c.id AND ue.userid = u.id AND ue.status = 0 AND e.status = 0)
                       ) q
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
            'completed' => dataset::TYPE_INT,
            'activities' => dataset::TYPE_INT,
            'progress' => dataset::TYPE_INT,
            'grade' => dataset::TYPE_FLOAT,
            'last_access' => dataset::TYPE_TIMESTAMP,
        ];
    }
}
