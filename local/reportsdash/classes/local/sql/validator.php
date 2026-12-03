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
 * Checks that admin-written SQL is a single read-only query.
 *
 * This is a guard against mistakes and casual abuse, not a sandbox: the query still runs with
 * the site's database rights. Only users with local/reportsdash:managesql may write SQL.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validator {
    /** @var string[] Keywords that may not appear outside string literals. */
    const BANNED_WORDS = [
        'ALTER', 'ANALYZE', 'ATTACH', 'CALL', 'COPY', 'CREATE', 'DEALLOCATE', 'DELETE', 'DETACH', 'DO', 'DROP',
        'EXEC', 'EXECUTE', 'GRANT', 'HANDLER', 'INSERT', 'INTO', 'LOAD', 'LOCK', 'MERGE', 'OUTFILE', 'DUMPFILE',
        'PREPARE', 'RENAME', 'RESET', 'REVOKE', 'SET', 'SHUTDOWN', 'TRUNCATE', 'UNLOCK', 'UPDATE',
        'VACUUM',
    ];

    /** @var string[] Functions that read files, sleep or otherwise reach outside the query. */
    const BANNED_FUNCTIONS = [
        'BENCHMARK', 'SLEEP', 'PG_SLEEP', 'PG_SLEEP_FOR', 'PG_SLEEP_UNTIL', 'PG_READ_FILE', 'PG_READ_BINARY_FILE',
        'PG_LS_DIR', 'PG_STAT_FILE', 'LO_IMPORT', 'LO_EXPORT', 'LOAD_FILE', 'DBLINK', 'DBLINK_EXEC',
        'PG_TERMINATE_BACKEND', 'PG_CANCEL_BACKEND', 'SET_CONFIG', 'WAITFOR', 'XP_CMDSHELL', 'OPENROWSET',
    ];

    /**
     * Validate SQL. Placeholders (%%NAME%%) are allowed and ignored by the checks.
     *
     * @param string $sql
     * @return string[] Error messages (lang string keys with {$a}); empty when the SQL is acceptable.
     */
    public static function validate(string $sql): array {
        $errors = [];
        $sql = self::strip_trailing_semicolon($sql);
        if (trim($sql) === '') {
            return [['key' => 'sqlempty', 'a' => null]];
        }

        $code = self::code_only($sql);
        if ($code === null) {
            return [['key' => 'sqlunterminated', 'a' => null]];
        }
        // Placeholders are replaced later; treat them as plain identifiers here.
        $code = preg_replace('/%%[A-Z0-9_]+(?::[^%]*)?%%/i', ' rdplaceholder ', $code);

        if (!preg_match('/^\s*(SELECT|WITH)\b/i', $code)) {
            $errors[] = ['key' => 'sqlnotselect', 'a' => null];
        }
        if (strpos($code, ';') !== false) {
            $errors[] = ['key' => 'sqlmultiple', 'a' => null];
        }
        if (preg_match('/--|\/\*|#/', $code)) {
            $errors[] = ['key' => 'sqlcomments', 'a' => null];
        }
        if (strpos($code, '?') !== false) {
            $errors[] = ['key' => 'sqlquestionmark', 'a' => null];
        }
        if (preg_match('/(?<![:\w]):[a-z_][a-z0-9_]*/i', $code, $m)) {
            $errors[] = ['key' => 'sqlnamedparam', 'a' => $m[0]];
        }
        foreach (self::BANNED_WORDS as $word) {
            if (preg_match('/\b' . $word . '\b/i', $code)) {
                $errors[] = ['key' => 'sqlbannedword', 'a' => $word];
            }
        }
        foreach (self::BANNED_FUNCTIONS as $fn) {
            if (preg_match('/\b' . $fn . '\s*\(/i', $code)) {
                $errors[] = ['key' => 'sqlbannedword', 'a' => $fn];
            }
        }
        if (preg_match('/\bFROM\b/i', $code) && !preg_match('/\{[a-z0-9_]+\}/i', $code)) {
            $errors[] = ['key' => 'sqlnoprefix', 'a' => null];
        }
        return $errors;
    }

    /**
     * Remove one trailing semicolon and whitespace, which people often type out of habit.
     *
     * @param string $sql
     * @return string
     */
    public static function strip_trailing_semicolon(string $sql): string {
        return preg_replace('/;\s*$/', '', rtrim($sql));
    }

    /**
     * Blank out the contents of quoted strings and quoted identifiers so keyword checks
     * do not trip on data such as 'deleted'. Quotes themselves are kept.
     *
     * @param string $sql
     * @return string|null Null when a quote is not closed.
     */
    public static function code_only(string $sql): ?string {
        $out = '';
        $len = strlen($sql);
        $i = 0;
        while ($i < $len) {
            $c = $sql[$i];
            if ($c === "'" || $c === '"' || $c === chr(96)) {
                $quote = $c;
                $out .= $quote;
                $i++;
                $closed = false;
                while ($i < $len) {
                    if ($sql[$i] === '\\' && $quote === "'" && $i + 1 < $len) {
                        $i += 2;
                        continue;
                    }
                    if ($sql[$i] === $quote) {
                        // A doubled quote is an escaped quote.
                        if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                            $i += 2;
                            continue;
                        }
                        $closed = true;
                        break;
                    }
                    $i++;
                }
                if (!$closed) {
                    return null;
                }
                $out .= $quote;
                $i++;
                continue;
            }
            $out .= $c;
            $i++;
        }
        return $out;
    }
}
