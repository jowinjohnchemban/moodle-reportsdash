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
 * @package    local_reportsdash
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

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
            $list->add_from_sql("SELECT contextid FROM {{$table}} WHERE ownerid = :o OR usermodified = :m",
                ['o' => $userid, 'm' => $userid]);
        }
        $list->add_from_sql("SELECT d.contextid FROM {local_reportsdash_dash} d
                               JOIN {local_reportsdash_widget} w ON w.dashid = d.id
                              WHERE w.usermodified = :m", ['m' => $userid]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $ctx = $userlist->get_context()->id;
        foreach (['local_reportsdash_dash', 'local_reportsdash_source'] as $table) {
            $userlist->add_from_sql('ownerid', "SELECT ownerid FROM {{$table}} WHERE contextid = :c", ['c' => $ctx]);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {{$table}} WHERE contextid = :c", ['c' => $ctx]);
        }
        $userlist->add_from_sql('usermodified', "SELECT w.usermodified FROM {local_reportsdash_widget} w
                JOIN {local_reportsdash_dash} d ON d.id = w.dashid WHERE d.contextid = :c", ['c' => $ctx]);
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
                $records = $DB->get_records_select($table, 'contextid = :c AND (ownerid = :o OR usermodified = :m)',
                    ['c' => $context->id, 'o' => $userid, 'm' => $userid], 'id', 'id, name, ownerid, timemodified');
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
    }

    /**
     * Clear one user's ids.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        self::clear_users([$contextlist->get_user()->id]);
    }

    /**
     * Clear several users' ids.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::clear_users($userlist->get_userids());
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
        foreach (self::MODIFIED as $table) {
            $DB->set_field_select($table, 'usermodified', 0, "usermodified $in", $params);
        }
    }
}
