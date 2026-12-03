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

namespace local_reportsdash;

use local_reportsdash\local\sql\placeholders;
use local_reportsdash\local\sql\validator;

/**
 * SQL validator and placeholder tests.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\sql\validator
 * @covers     \local_reportsdash\local\sql\placeholders
 */
final class sql_test extends \basic_testcase {
    /**
     * Queries that must be accepted.
     *
     * @return array
     */
    public static function valid_provider(): array {
        return [
            'simple' => ['SELECT u.id, u.firstname FROM {user} u WHERE u.deleted = 0'],
            'trailing semicolon' => ['SELECT id FROM {course};'],
            'cte' => ['WITH x AS (SELECT id FROM {course}) SELECT * FROM x'],
            'banned word inside string' => ["SELECT id FROM {logstore_standard_log} WHERE crud = 'delete; drop'"],
            'postgres cast' => ['SELECT id::text FROM {user}'],
            'replace function' => ["SELECT REPLACE(fullname, 'a', 'b') FROM {course}"],
            'placeholders' => ['SELECT id FROM {course} c WHERE c.id = %%COURSEID%% %%FILTER_COURSES:c.id%%'],
            'no table' => ['SELECT 1'],
        ];
    }

    /**
     * Valid SQL passes.
     *
     * @dataProvider valid_provider
     * @param string $sql
     */
    public function test_valid(string $sql): void {
        $this->assertSame([], validator::validate($sql));
    }

    /**
     * Queries that must be rejected, with the expected error key.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'empty' => ['  ', 'sqlempty'],
            'delete' => ['DELETE FROM {user}', 'sqlnotselect'],
            'two statements' => ['SELECT 1; DROP TABLE {user}', 'sqlmultiple'],
            'raw prefix' => ['SELECT * FROM mdl_user', 'sqlnoprefix'],
            'select into' => ['SELECT * INTO x FROM {user}', 'sqlbannedword'],
            'sleep' => ['SELECT pg_sleep(10) FROM {user}', 'sqlbannedword'],
            'comment' => ['SELECT * FROM {user} -- x', 'sqlcomments'],
            'named param' => ['SELECT * FROM {user} WHERE id = :id', 'sqlnamedparam'],
            'question mark' => ['SELECT * FROM {user} WHERE id = ?', 'sqlquestionmark'],
            'unterminated' => ["SELECT 'abc FROM {user}", 'sqlunterminated'],
        ];
    }

    /**
     * Invalid SQL fails with the right error.
     *
     * @dataProvider invalid_provider
     * @param string $sql
     * @param string $key
     */
    public function test_invalid(string $sql, string $key): void {
        $keys = array_column(validator::validate($sql), 'key');
        $this->assertContains($key, $keys);
    }

    /**
     * Placeholders become parameters; filter clauses appear only when the filter has a value.
     */
    public function test_placeholders(): void {
        $p = new placeholders(
            ['courseid' => 5, 'userid' => 7, 'wwwroot' => 'https://x'],
            ['courses' => 3, 'starttime' => 100, 'name' => '', 'tags' => [1, 2]]
        );
        [$sql, $params] = $p->apply('SELECT %%WWWROOT%% FROM {c} c WHERE c.id = %%COURSEID%% AND u = %%USERID%%'
            . ' %%FILTER_COURSES:c.id%% %%FILTER_STARTTIME:l.time%% %%FILTER_NAME:c.name:LIKE%% %%FILTER_TAGS:t.id%%');
        $this->assertStringContainsString('AND c.id = :rdp4', $sql);
        $this->assertStringContainsString('l.time >= :rdp5', $sql);
        $this->assertStringContainsString('t.id IN (:rdp6, :rdp7)', $sql);
        $this->assertStringNotContainsString('c.name', $sql);
        $this->assertSame(['rdp1' => 'https://x', 'rdp2' => 5, 'rdp3' => 7, 'rdp4' => 3, 'rdp5' => 100,
            'rdp6' => '1', 'rdp7' => '2'], $params);
    }

    /**
     * Column names in filter placeholders are checked.
     */
    public function test_placeholder_bad_column(): void {
        $this->expectException(\invalid_parameter_exception::class);
        (new placeholders([], ['courses' => 1]))->apply('%%FILTER_COURSES:c.id) OR (1=1%%');
    }

    /**
     * Used filters are discovered from the SQL.
     */
    public function test_used_filters(): void {
        $this->assertSame(
            ['COURSES', 'DATERANGE'],
            placeholders::used_filters('%%FILTER_COURSES:c.id%% AND t > %%STARTTIME%%')
        );
    }
}
