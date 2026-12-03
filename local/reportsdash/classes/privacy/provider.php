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

namespace local_reportsdash\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider. Dashboards and sources are site content; for a user we record only who
 * owns or last changed them. On deletion we clear those ids and keep the content.
 *
 * The daily activity summary is personal data, stored per course: it is exported in the course's
 * context (the system context for site-level activity) and deleted with the user.
 *
 * Scheduled emails record who made them and who receives them. A deleted user is taken off the
 * recipient lists; the emails go to a mail server outside Moodle.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables that carry ownerid. */
    const OWNED = ['local_reportsdash_dash', 'local_reportsdash_source'];

    /** @var string[] Tables that carry usermodified. */
    const MODIFIED = ['local_reportsdash_dash', 'local_reportsdash_source', 'local_reportsdash_widget',
        'local_reportsdash_audience'];

    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (['local_reportsdash_dash' => 'dash', 'local_reportsdash_source' => 'source'] as $table => $key) {
            $collection->add_database_table($table, [
                'name' => 'privacy:metadata:' . $key . ':name',
                'ownerid' => 'privacy:metadata:ownerid',
                'usermodified' => 'privacy:metadata:usermodified',
                'timemodified' => 'privacy:metadata:timemodified',
            ], 'privacy:metadata:' . $key);
        }
        foreach (['local_reportsdash_widget' => 'widget', 'local_reportsdash_audience' => 'audience'] as $table => $key) {
            $collection->add_database_table($table, [
                'usermodified' => 'privacy:metadata:usermodified',
                'timemodified' => 'privacy:metadata:timemodified',
            ], 'privacy:metadata:' . $key);
        }
        $collection->add_database_table('local_reportsdash_stat_daily', [
            'day' => 'privacy:metadata:stat:day',
            'courseid' => 'privacy:metadata:stat:courseid',
            'userid' => 'privacy:metadata:stat:userid',
            'events' => 'privacy:metadata:stat:events',
            'timespent' => 'privacy:metadata:stat:timespent',
        ], 'privacy:metadata:stat');
        $collection->add_database_table('local_reportsdash_schedule', [
            'userid' => 'privacy:metadata:schedule:userid',
            'recipients' => 'privacy:metadata:schedule:recipients',
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:schedule');
        $collection->add_external_location_link('email', [
            'email' => 'privacy:metadata:email:email',
            'data' => 'privacy:metadata:email:data',
        ], 'privacy:metadata:email');
        $collection->add_subsystem_link('core_cache', [], 'privacy:metadata:cache');
        return $collection;
    }

    /**
     * Contexts with data for a user: the dashboard and source contexts they own or changed.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (['local_reportsdash_dash', 'local_reportsdash_source'] as $table) {
            $sql = "SELECT contextid FROM {{$table}} WHERE ownerid = :o OR usermodified = :m";
            $list->add_from_sql($sql, ['o' => $userid, 'm' => $userid]);
        }
        $sql = "SELECT d.contextid FROM {local_reportsdash_dash} d
                  JOIN {local_reportsdash_widget} w ON w.dashid = d.id
                 WHERE w.usermodified = :m";
        $list->add_from_sql($sql, ['m' => $userid]);
        foreach (self::schedules_of($userid) as $schedule) {
            $sql = "SELECT contextid FROM {local_reportsdash_dash} WHERE id = :d";
            $list->add_from_sql($sql, ['d' => $schedule->dashid]);
        }
        $sql = "SELECT ctx.id FROM {context} ctx
                  JOIN {local_reportsdash_stat_daily} s ON s.courseid = ctx.instanceid AND ctx.contextlevel = :lvl
                 WHERE s.userid = :u AND s.courseid <> :site";
        $list->add_from_sql($sql, ['lvl' => CONTEXT_COURSE, 'u' => $userid, 'site' => SITEID]);
        $sql = "SELECT ctx.id FROM {context} ctx
                 WHERE ctx.contextlevel = :lvl AND EXISTS (SELECT 1 FROM {local_reportsdash_stat_daily} s
                       WHERE s.userid = :u AND (s.courseid = 0 OR s.courseid = :site))";
        $list->add_from_sql($sql, ['lvl' => CONTEXT_SYSTEM, 'u' => $userid, 'site' => SITEID]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        global $DB;
        $ctx = $userlist->get_context()->id;
        foreach (['local_reportsdash_dash', 'local_reportsdash_source'] as $table) {
            $userlist->add_from_sql('ownerid', "SELECT ownerid FROM {{$table}} WHERE contextid = :c", ['c' => $ctx]);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {{$table}} WHERE contextid = :c", ['c' => $ctx]);
        }
        $sql = "SELECT w.usermodified FROM {local_reportsdash_widget} w
                  JOIN {local_reportsdash_dash} d ON d.id = w.dashid WHERE d.contextid = :c";
        $userlist->add_from_sql('usermodified', $sql, ['c' => $ctx]);
        $sql = "SELECT s.userid FROM {local_reportsdash_schedule} s
                  JOIN {local_reportsdash_dash} d ON d.id = s.dashid WHERE d.contextid = :c";
        $userlist->add_from_sql('userid', $sql, ['c' => $ctx]);
        $ids = [];
        $sql = "SELECT s.id, s.recipients FROM {local_reportsdash_schedule} s
                  JOIN {local_reportsdash_dash} d ON d.id = s.dashid WHERE d.contextid = :c";
        foreach ($DB->get_records_sql($sql, ['c' => $ctx]) as $s) {
            $ids = array_merge($ids, self::recipient_ids($s->recipients));
        }
        $userlist->add_users(array_unique($ids));
        [$where, $params] = self::stat_where($userlist->get_context());
        if ($where) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_reportsdash_stat_daily} WHERE {$where}", $params);
        }
    }

    /**
     * User ids in a schedule's recipients JSON.
     *
     * @param string|null $json
     * @return int[]
     */
    protected static function recipient_ids(?string $json): array {
        $data = json_decode((string)$json, true);
        return array_map('intval', (array)($data['userids'] ?? []));
    }

    /**
     * Schedules a user made or receives.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    protected static function schedules_of(int $userid): array {
        global $DB;
        $out = [];
        $fields = 'id, dashid, userid, recipients, frequency';
        foreach ($DB->get_records('local_reportsdash_schedule', null, 'id', $fields) as $s) {
            if ((int)$s->userid === $userid || in_array($userid, self::recipient_ids($s->recipients), true)) {
                $out[$s->id] = $s;
            }
        }
        return $out;
    }

    /**
     * Take users off schedules: as creator (set to 0) and as recipient.
     *
     * @param int[] $userids
     * @param int[]|null $dashids Only these dashboards; null for all.
     */
    protected static function remove_from_schedules(array $userids, ?array $dashids = null) {
        global $DB;
        $userids = array_map('intval', $userids);
        foreach ($DB->get_records('local_reportsdash_schedule', null, 'id', 'id, dashid, userid, recipients') as $s) {
            if ($dashids !== null && !in_array((int)$s->dashid, $dashids)) {
                continue;
            }
            $ids = self::recipient_ids($s->recipients);
            $keep = array_values(array_diff($ids, $userids));
            $update = [];
            if (count($keep) !== count($ids)) {
                $update['recipients'] = json_encode(['userids' => $keep]);
            }
            if (in_array((int)$s->userid, $userids, true)) {
                $update['userid'] = 0;
            }
            if ($update) {
                $DB->update_record('local_reportsdash_schedule', (object)(['id' => $s->id] + $update));
            }
        }
    }

    /**
     * Summary rows that belong to a context: a course's rows, or site-level rows for the system context.
     *
     * @param \context $context
     * @return array [string $where, array $params]; empty where for other contexts.
     */
    protected static function stat_where(\context $context): array {
        if ($context->contextlevel == CONTEXT_COURSE && $context->instanceid != SITEID) {
            return ['courseid = :statcourse', ['statcourse' => $context->instanceid]];
        }
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            return ['(courseid = 0 OR courseid = :statsite)', ['statsite' => SITEID]];
        }
        return ['', []];
    }

    /**
     * Export the names of dashboards and sources the user owns or changed.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            foreach (['local_reportsdash_dash' => 'dashboards', 'local_reportsdash_source' => 'sources'] as $table => $key) {
                $records = $DB->get_records_select(
                    $table,
                    'contextid = :c AND (ownerid = :o OR usermodified = :m)',
                    ['c' => $context->id, 'o' => $userid, 'm' => $userid],
                    'id',
                    'id, name, ownerid, timemodified'
                );
                if (!$records) {
                    continue;
                }
                $data = [];
                foreach ($records as $r) {
                    $data[] = [
                        'name' => $r->name,
                        'owner' => (int)$r->ownerid === (int)$userid ? get_string('yes') : get_string('no'),
                        'timemodified' => \core_privacy\local\request\transform::datetime($r->timemodified),
                    ];
                }
                writer::with_context($context)->export_data([get_string('pluginname', 'local_reportsdash'),
                    get_string($key, 'local_reportsdash')], (object)['items' => $data]);
            }
            $mine = [];
            foreach (self::schedules_of($userid) as $s) {
                if ((int)$DB->get_field('local_reportsdash_dash', 'contextid', ['id' => $s->dashid]) === (int)$context->id) {
                    $mine[] = [
                        'dashboard' => format_string($DB->get_field('local_reportsdash_dash', 'name', ['id' => $s->dashid])),
                        'frequency' => get_string('frequency_' . $s->frequency, 'local_reportsdash'),
                        'madebyyou' => (int)$s->userid === (int)$userid ? get_string('yes') : get_string('no'),
                        'recipient' => in_array((int)$userid, self::recipient_ids($s->recipients), true)
                            ? get_string('yes') : get_string('no'),
                    ];
                }
            }
            if ($mine) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_reportsdash'),
                    get_string('schedules', 'local_reportsdash')], (object)['schedules' => $mine]);
            }
            [$where, $params] = self::stat_where($context);
            if (!$where) {
                continue;
            }
            $rows = $DB->get_records_select(
                'local_reportsdash_stat_daily',
                "userid = :statuser AND {$where}",
                $params + ['statuser' => $userid],
                'day, courseid',
                'id, day, events, timespent'
            );
            if ($rows) {
                $data = [];
                foreach ($rows as $r) {
                    $data[] = [
                        'day' => \core_privacy\local\request\transform::date($r->day),
                        'events' => (int)$r->events,
                        'timespent' => format_time((int)$r->timespent),
                    ];
                }
                writer::with_context($context)->export_data([get_string('pluginname', 'local_reportsdash'),
                    get_string('activity', 'local_reportsdash')], (object)['days' => $data]);
            }
        }
    }

    /**
     * Clear user ids in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        foreach (self::OWNED as $table) {
            $DB->set_field($table, 'ownerid', 0, ['contextid' => $context->id]);
            $DB->set_field($table, 'usermodified', 0, ['contextid' => $context->id]);
        }
        $dashids = $DB->get_fieldset_select('local_reportsdash_dash', 'id', 'contextid = :c', ['c' => $context->id]);
        if ($dashids) {
            [$in, $params] = $DB->get_in_or_equal($dashids);
            $DB->set_field_select('local_reportsdash_widget', 'usermodified', 0, "dashid $in", $params);
            $DB->set_field_select('local_reportsdash_audience', 'usermodified', 0, "dashid $in", $params);
        }
        [$where, $params] = self::stat_where($context);
        if ($where) {
            $DB->delete_records_select('local_reportsdash_stat_daily', $where, $params);
        }
        if ($dashids) {
            foreach ($DB->get_records_list('local_reportsdash_schedule', 'dashid', $dashids) as $s) {
                $DB->update_record('local_reportsdash_schedule', (object)['id' => $s->id, 'userid' => 0,
                    'recipients' => json_encode(['userids' => []]), 'enabled' => 0]);
            }
        }
    }

    /**
     * Clear one user's ids.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        self::clear_users([$userid]);
        self::remove_from_schedules([$userid]);
        foreach ($contextlist->get_contexts() as $context) {
            [$where, $params] = self::stat_where($context);
            if ($where) {
                $DB->delete_records_select(
                    'local_reportsdash_stat_daily',
                    "userid = :statuser AND {$where}",
                    $params + ['statuser' => $userid]
                );
            }
        }
    }

    /**
     * Clear several users' ids.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $userids = $userlist->get_userids();
        self::clear_users($userids);
        self::remove_from_schedules($userids, array_map('intval', $DB->get_fieldset_select(
            'local_reportsdash_dash',
            'id',
            'contextid = :c',
            ['c' => $userlist->get_context()->id]
        )));
        [$where, $params] = self::stat_where($userlist->get_context());
        if ($where && $userids) {
            [$in, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'statu');
            $DB->delete_records_select('local_reportsdash_stat_daily', "userid {$in} AND {$where}", $params + $inparams);
        }
    }

    /**
     * Replace user ids by 0 everywhere.
     *
     * @param int[] $userids
     */
    protected static function clear_users(array $userids) {
        global $DB;
        if (!$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids);
        foreach (self::OWNED as $table) {
            $DB->set_field_select($table, 'ownerid', 0, "ownerid $in", $params);
        }
        foreach (array_merge(self::MODIFIED, ['local_reportsdash_schedule']) as $table) {
            $DB->set_field_select($table, 'usermodified', 0, "usermodified $in", $params);
        }
    }
}
