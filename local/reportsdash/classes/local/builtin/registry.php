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

use local_reportsdash\persistent\source;

/**
 * The pre-built reports, and the shared sources made from them.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var string[] Report classes, in the order they are listed. */
    const REPORTS = [
        daily_activity::class,
        course_activity::class,
        time_spent::class,
        courses_overview::class,
        enrolments::class,
        course_completion::class,
        learner_progress::class,
        grade_distribution::class,
        my_courses::class,
        new_users::class,
    ];

    /** @var string[] Groups, in the order they are listed. */
    const GROUPS = ['activity', 'courses', 'learners', 'users'];

    /** Cache time of the sources made on install. Activity data changes once a day. */
    const DEFAULT_TTL = 900;

    /**
     * All reports.
     *
     * @return report[] Keyed by report key.
     */
    public static function all(): array {
        $out = [];
        foreach (self::REPORTS as $class) {
            $out[$class::key()] = new $class();
        }
        return $out;
    }

    /**
     * One report.
     *
     * @param string $key
     * @return report|null
     */
    public static function get(string $key): ?report {
        $all = self::all();
        return $all[$key] ?? null;
    }

    /**
     * Report names by group, for a select with option groups.
     *
     * @return array [group name => [key => name]]
     */
    public static function options(): array {
        $out = [];
        $all = self::all();
        foreach (self::GROUPS as $group) {
            $label = get_string('builtingroup_' . $group, 'local_reportsdash');
            foreach ($all as $key => $report) {
                if ($report->get_group() === $group && $report->is_available()) {
                    $out[$label][$key] = $report->get_name();
                }
            }
        }
        return $out;
    }

    /**
     * Sources made from a report, shared ones first.
     *
     * @param string $key
     * @return source[]
     */
    public static function sources_for(string $key): array {
        $out = [];
        foreach (source::get_records(['type' => source::TYPE_BUILTIN], 'shared', 'DESC') as $record) {
            if ($record->get_builtin() === $key) {
                $out[] = $record;
            }
        }
        return $out;
    }

    /**
     * Make a shared source for every available report that has none, so pre-built reports are
     * ready to use after install. Runs on install, upgrade and with the build_stats task: on a new
     * site this plugin installs before the standard log, so the activity reports become available
     * only later. A report is remembered once it has a source, so one an admin deletes stays deleted.
     *
     * @return int Sources made.
     */
    public static function install_sources(): int {
        $done = array_filter(explode(',', (string)get_config('local_reportsdash', 'builtinmade')));
        $made = 0;
        foreach (self::all() as $key => $report) {
            if (in_array($key, $done, true)) {
                continue;
            }
            if (!self::sources_for($key)) {
                if (!$report->is_available()) {
                    continue;
                }
                self::make_source($key);
                $made++;
            }
            $done[] = $key;
        }
        set_config('builtinmade', implode(',', $done), 'local_reportsdash');
        return $made;
    }

    /**
     * Make a shared source for a report.
     *
     * @param string $key
     * @return source
     */
    public static function make_source(string $key): source {
        $report = self::get($key);
        if (!$report) {
            throw new \moodle_exception('builtinmissing', 'local_reportsdash', '', $key);
        }
        $record = new source(0, (object)[
            'name' => $report->get_name(),
            'description' => $report->get_description(),
            'type' => source::TYPE_BUILTIN,
            'shared' => 1,
            'cachettl' => self::DEFAULT_TTL,
        ]);
        $record->set_json('config', ['report' => $key]);
        $record->create();
        return $record;
    }
}
