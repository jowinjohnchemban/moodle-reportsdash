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

namespace local_reportsdash\local\sql;

/**
 * Instructions for an AI assistant (ChatGPT, Claude, Copilot...) that writes a report's SQL.
 *
 * The text is ai/sql_guide.md with this site's Moodle version, database and row cap filled in. People
 * copy it together with what the report should show, and paste the query they get back.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_guide {
    /** Path of the guide, from the plugin's folder. */
    const FILE = '/ai/sql_guide.md';

    /**
     * The guide for this site.
     *
     * @return string Markdown.
     */
    public static function text(): string {
        global $CFG, $DB;
        $families = ['mysql' => 'MySQL or MariaDB', 'postgres' => 'PostgreSQL', 'mssql' => 'Microsoft SQL Server',
            'oracle' => 'Oracle'];
        $family = $DB->get_dbfamily();
        $text = file_get_contents(__DIR__ . '/../../../' . ltrim(self::FILE, '/'));
        return strtr($text, [
            '{{MOODLEVERSION}}' => preg_replace('/\s*\(.*$/', '', (string)$CFG->release),
            '{{DBFAMILY}}' => $families[$family] ?? $family,
            '{{MAXROWS}}' => (string)\local_reportsdash\local\runner::max_rows(),
        ]);
    }

    /**
     * The guide followed by the person's requirement, ready to paste into an assistant.
     *
     * @param string $requirement What the report should show, in their words.
     * @return string
     */
    public static function prompt(string $requirement): string {
        $requirement = trim($requirement);
        return self::text() . "\n## What the report should show\n\n"
            . ($requirement !== '' ? $requirement : '(I will describe it in my next message.)') . "\n";
    }

    /**
     * The SQL examples in the guide, for tests.
     *
     * @return string[]
     */
    public static function examples(): array {
        preg_match_all('/\x60{3}sql\R(.*?)\x60{3}/s', self::text(), $m);
        return $m[1];
    }
}
