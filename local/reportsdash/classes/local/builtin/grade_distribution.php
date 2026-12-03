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
 * How many learners have a course total in each 10% band.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_distribution extends report {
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
        $bands = [];
        for ($i = 0; $i < 10; $i++) {
            $label = ($i * 10) . '-' . ($i === 9 ? 100 : $i * 10 + 9) . '%';
            $bands[] = "WHEN {$i} THEN '{$label}'";
        }
        $labels = implode(' ', $bands);
        return "SELECT CASE q.band {$labels} END AS grade_band, COUNT(1) AS learners
                  FROM (SELECT CASE WHEN gg.finalgrade >= gi.grademax THEN 9
                                    WHEN gg.finalgrade <= gi.grademin THEN 0
                                    ELSE FLOOR(10 * (gg.finalgrade - gi.grademin) / (gi.grademax - gi.grademin)) END AS band
                          FROM {grade_grades} gg
                          JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.itemtype = 'course'
                          JOIN {user} u ON u.id = gg.userid AND u.deleted = 0
                         WHERE gg.finalgrade IS NOT NULL AND gi.grademax > gi.grademin
                               AND gi.courseid <> %%SITEID%%" . self::course_scope('gi.courseid', $incourse) . "
                       ) q
              GROUP BY q.band
              ORDER BY q.band";
    }

    /**
     * Column types.
     *
     * @return array
     */
    public function get_column_types(): array {
        return [
            'grade_band' => dataset::TYPE_TEXT,
            'learners' => dataset::TYPE_INT,
        ];
    }
}
