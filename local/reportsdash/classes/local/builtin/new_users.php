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
 * Accounts created per day and authentication method.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class new_users extends report {
    /**
     * Group.
     *
     * @return string
     */
    public function get_group(): string {
        return 'users';
    }

    /**
     * Query.
     *
     * @param bool $incourse
     * @return string
     */
    public function get_sql(bool $incourse): string {
        $day = self::day_expr('u.timecreated');
        return "SELECT q.day, q.auth, COUNT(1) AS users
                  FROM (SELECT {$day} AS day, u.auth
                          FROM {user} u
                         WHERE u.deleted = 0 AND u.username <> 'guest' AND u.timecreated > 0" .
                               self::date_scope('u.timecreated') . "
                       ) q
              GROUP BY q.day, q.auth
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
            'auth' => dataset::TYPE_TEXT,
            'users' => dataset::TYPE_INT,
        ];
    }
}
