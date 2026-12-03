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

namespace local_reportsdash\local;

/**
 * Daily activity summary: one row per day, course and user with the number of log events and the
 * estimated time spent. Built from the standard log once a day, so reports never scan the log.
 *
 * Time spent: the gap between two events of the same user counts towards the course of the first
 * event when it is no longer than the session timeout setting. Longer gaps count as a new visit.
 * Events done while "logged in as" another user are left out.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stats {
    /** Summary table. */
    const TABLE = 'local_reportsdash_stat_daily';

    /** Days summarised on the first run, when the setting is empty. */
    const DEFAULT_BACKFILL = 30;

    /** Session timeout in seconds when the setting is empty. */
    const DEFAULT_TIMEOUT = 1800;

    /** Rows written per insert. */
    const BATCH = 500;

    /**
     * Is the standard log there to read?
     *
     * @return bool
     */
    public static function available(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('logstore_standard_log');
    }

    /**
     * Start of the day containing $time, in the server timezone.
     *
     * @param int $time
     * @return int
     */
    public static function day_start(int $time): int {
        $date = new \DateTime('@' . $time);
        $date->setTimezone(\core_date::get_server_timezone_object());
        $date->setTime(0, 0, 0);
        return $date->getTimestamp();
    }

    /**
     * Start of the day $days after the day starting at $day (negative for earlier). Safe across DST changes.
     *
     * @param int $day
     * @param int $days
     * @return int
     */
    public static function add_days(int $day, int $days): int {
        $date = new \DateTime('@' . $day);
        $date->setTimezone(\core_date::get_server_timezone_object());
        $date->modify(($days >= 0 ? '+' : '') . $days . ' days');
        $date->setTime(0, 0, 0);
        return $date->getTimestamp();
    }

    /**
     * Session timeout in seconds.
     *
     * @return int
     */
    public static function session_timeout(): int {
        $timeout = (int)get_config('local_reportsdash', 'statssessiontimeout');
        return $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT;
    }

    /**
     * Summarise every whole day not done yet, up to yesterday.
     *
     * @param int $now Current time (tests pass a fixed one).
     * @param int $maxdays Stop after this many days; 0 for no limit.
     * @param \progress_trace|null $trace
     * @return int Days summarised.
     */
    public static function build(int $now = 0, int $maxdays = 0, ?\progress_trace $trace = null): int {
        if (!self::available()) {
            return 0;
        }
        $today = self::day_start($now ?: time());
        $next = self::next_day($today);
        $done = 0;
        while ($next < $today && (!$maxdays || $done < $maxdays)) {
            $rows = self::build_day($next);
            if ($trace) {
                $trace->output(userdate($next, '%Y-%m-%d', \core_date::get_server_timezone()) . ": {$rows} rows");
            }
            $next = self::add_days($next, 1);
            set_config('statsnextday', $next, 'local_reportsdash');
            $done++;
        }
        return $done;
    }

    /**
     * Summarise one day, replacing what was stored for it.
     *
     * @param int $day Start of the day.
     * @return int Rows written.
     */
    public static function build_day(int $day): int {
        global $DB;
        $end = self::add_days($day, 1);
        $timeout = self::session_timeout();
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['day' => $day]);

        $rs = $DB->get_recordset_select(
            'logstore_standard_log',
            'timecreated >= :start AND timecreated < :end AND userid > 0 AND anonymous = 0 AND realuserid IS NULL',
            ['start' => $day, 'end' => $end],
            'userid, timecreated, id',
            'id, userid, courseid, timecreated'
        );
        $written = 0;
        $pending = [];
        $user = 0;
        $courses = [];
        $prev = null;
        $flush = function () use (&$courses, &$pending, &$written, &$user, $day, $DB) {
            foreach ($courses as $courseid => [$events, $time]) {
                $pending[] = ['day' => $day, 'courseid' => $courseid, 'userid' => $user, 'events' => $events,
                    'timespent' => $time];
            }
            $courses = [];
            if (count($pending) >= self::BATCH) {
                $DB->insert_records(self::TABLE, $pending);
                $written += count($pending);
                $pending = [];
            }
        };
        foreach ($rs as $row) {
            $userid = (int)$row->userid;
            $courseid = (int)$row->courseid;
            if ($userid !== $user) {
                $flush();
                $user = $userid;
                $prev = null;
            }
            if (!isset($courses[$courseid])) {
                $courses[$courseid] = [0, 0];
            }
            $courses[$courseid][0]++;
            if ($prev !== null) {
                $gap = (int)$row->timecreated - (int)$prev->timecreated;
                if ($gap > 0 && $gap <= $timeout) {
                    $courses[(int)$prev->courseid][1] += $gap;
                }
            }
            $prev = $row;
        }
        $rs->close();
        $flush();
        if ($pending) {
            $DB->insert_records(self::TABLE, $pending);
            $written += count($pending);
        }
        $transaction->allow_commit();
        return $written;
    }

    /**
     * The first day still to summarise: the stored one, or on the first run the start of the backfill.
     *
     * @param int $today Start of today.
     * @return int
     */
    protected static function next_day(int $today): int {
        $next = (int)get_config('local_reportsdash', 'statsnextday');
        if (!$next) {
            $backfill = (int)get_config('local_reportsdash', 'statsbackfill');
            $next = self::add_days($today, -($backfill > 0 ? $backfill : self::DEFAULT_BACKFILL));
        }
        return $next;
    }

    /**
     * How many days build() would summarise now, for a progress bar.
     *
     * @param int $now
     * @return int
     */
    public static function days_to_build(int $now = 0): int {
        $today = self::day_start($now ?: time());
        $days = 0;
        for ($day = self::next_day($today); $day < $today; $day = self::add_days($day, 1)) {
            $days++;
        }
        return $days;
    }

    /**
     * Whether the summary is not ready yet: never made, or more than a night behind (catching up).
     *
     * @param int $now Current time (tests pass a fixed one).
     * @return bool
     */
    public static function is_pending(int $now = 0): bool {
        if (!self::available()) {
            return false;
        }
        $next = (int)get_config('local_reportsdash', 'statsnextday');
        return !$next || $next < self::add_days(self::day_start($now ?: time()), -1);
    }

    /**
     * First and last summarised day, for the "data from ... to ..." note.
     *
     * @return array [int $first, int $last] or [0, 0].
     */
    public static function range(): array {
        global $DB;
        $r = $DB->get_record_sql('SELECT MIN(day) AS first, MAX(day) AS last FROM {' . self::TABLE . '}');
        return [(int)($r->first ?? 0), (int)($r->last ?? 0)];
    }
}
