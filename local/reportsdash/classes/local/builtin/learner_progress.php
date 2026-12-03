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
 * Activity completion of each learner (users with a student role) per course.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_progress extends report {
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
        return "SELECT q.learner, q.course, q.completed, q.activities,
                       CASE WHEN q.activities > 0 THEN ROUND(100.0 * q.completed / q.activities, 0) ELSE 0 END AS progress,
                       q.last_access
                  FROM (SELECT {$learner} AS learner, c.shortname AS course, ula.timeaccess AS last_access,
                               (SELECT COUNT(1) FROM {course_modules} cm
                                 WHERE cm.course = c.id AND cm.completion > 0 AND cm.deletioninprogress = 0) AS activities,
                               (SELECT COUNT(1) FROM {course_modules_completion} cmc
                                  JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                                 WHERE cm.course = c.id AND cm.completion > 0 AND cm.deletioninprogress = 0
                                       AND cmc.userid = u.id AND cmc.completionstate IN (1, 2)) AS completed
                          FROM {course} c
                          JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = " . CONTEXT_COURSE . "
                          JOIN (SELECT DISTINCT e.courseid, ue.userid
                                  FROM {user_enrolments} ue
                                  JOIN {enrol} e ON e.id = ue.enrolid
                                 WHERE ue.status = 0 AND e.status = 0) en ON en.courseid = c.id
                          JOIN {user} u ON u.id = en.userid AND u.deleted = 0
                     LEFT JOIN {user_lastaccess} ula ON ula.courseid = c.id AND ula.userid = u.id
                         WHERE c.id <> %%SITEID%% AND c.enablecompletion = 1" . self::course_scope('c.id', $incourse) . "
                               AND EXISTS (SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                                            WHERE ra.contextid = ctx.id AND ra.userid = u.id AND r.archetype = 'student')
                       ) q
              ORDER BY q.course, q.learner";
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
            'completed' => dataset::TYPE_INT,
            'activities' => dataset::TYPE_INT,
            'progress' => dataset::TYPE_INT,
            'last_access' => dataset::TYPE_TIMESTAMP,
        ];
    }
}
