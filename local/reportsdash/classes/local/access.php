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

use local_reportsdash\persistent\audience;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;

/**
 * Permission rules. Every data request goes through these, not only page loads.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Can the user edit the dashboard (layout, widgets, settings)?
     *
     * @param dashboard $dash
     * @param int|null $userid
     * @return bool
     */
    public static function can_edit_dashboard(dashboard $dash, ?int $userid = null): bool {
        global $USER;
        $userid = $userid ?? (int)$USER->id;
        $context = $dash->get_context();
        if (has_capability('local/reportsdash:managedashboards', $context, $userid)) {
            return true;
        }
        return (int)$dash->get('ownerid') === $userid
            && has_capability('local/reportsdash:manageowndashboards', $context, $userid);
    }

    /**
     * Can the user create dashboards in a context?
     *
     * @param \context $context
     * @return bool
     */
    public static function can_create_dashboard(\context $context): bool {
        return has_any_capability(['local/reportsdash:managedashboards', 'local/reportsdash:manageowndashboards'], $context);
    }

    /**
     * Can the user view the dashboard where it is shown?
     *
     * @param dashboard $dash
     * @param \context $viewcontext Context where it is shown: the dashboard's own, or the course of the page.
     * @param int|null $userid
     * @return bool
     */
    public static function can_view_dashboard(dashboard $dash, \context $viewcontext, ?int $userid = null): bool {
        global $USER;
        $userid = $userid ?? (int)$USER->id;
        if (self::can_edit_dashboard($dash, $userid)) {
            return true;
        }
        if (!$dash->get('visible')) {
            return false;
        }
        if (has_capability('local/reportsdash:viewall', \context_system::instance(), $userid)) {
            return true;
        }
        if ((int)$dash->get('ownerid') === $userid) {
            return true;
        }
        if (!has_capability('local/reportsdash:view', $viewcontext, $userid)) {
            return false;
        }
        foreach (audience::get_records(['dashid' => $dash->get('id')]) as $aud) {
            if ($aud->get('type') === audience::TYPE_ALL) {
                return true;
            }
            if ($aud->get('type') === audience::TYPE_ROLE) {
                $wanted = array_map('intval', $aud->get_json('config')['roleids'] ?? []);
                foreach (get_user_roles($viewcontext, $userid, true) as $ra) {
                    if (in_array((int)$ra->roleid, $wanted, true)) {
                        return true;
                    }
                }
            }
            if (
                $aud->get('type') === audience::TYPE_COHORT && self::in_cohorts(
                    $userid,
                    array_map('intval', $aud->get_json('config')['cohortids'] ?? [])
                )
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Dashboards the user can view on a page: those of the context and, in a course, the site
     * dashboards offered in every course.
     *
     * @param \context $context System or course context.
     * @param int|null $userid
     * @return dashboard[]
     */
    public static function dashboards_for(\context $context, ?int $userid = null): array {
        $candidates = dashboard::get_records(['contextid' => $context->id], 'name');
        if ($context->contextlevel == CONTEXT_COURSE) {
            foreach (dashboard::get_records(['contextid' => SYSCONTEXTID], 'name') as $dash) {
                if ($dash->is_in_courses()) {
                    $candidates[] = $dash;
                }
            }
        }
        return array_values(array_filter($candidates, fn($dash) => self::can_view_dashboard($dash, $context, $userid)));
    }

    /**
     * Is the user a member of any of these cohorts?
     *
     * @param int $userid
     * @param int[] $cohortids
     * @return bool
     */
    protected static function in_cohorts(int $userid, array $cohortids): bool {
        global $DB;
        if (!$cohortids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        return $DB->record_exists_select('cohort_members', "userid = :userid AND cohortid {$insql}", $params);
    }

    /**
     * Throw unless the user can view the dashboard.
     *
     * @param dashboard $dash
     * @param \context $viewcontext
     */
    public static function require_view_dashboard(dashboard $dash, \context $viewcontext) {
        if (!self::can_view_dashboard($dash, $viewcontext)) {
            throw new \required_capability_exception($viewcontext, 'local/reportsdash:view', 'nopermissions', '');
        }
    }

    /**
     * Can the user create or edit this source (or SQL sources in general when $source is null)?
     *
     * @param source|null $source
     * @return bool
     */
    public static function can_manage_source(?source $source = null): bool {
        $context = \context_system::instance();
        if ($source === null || $source->get('type') === source::TYPE_SQL) {
            return has_capability('local/reportsdash:managesql', $context);
        }
        return has_capability('local/reportsdash:managesources', $context);
    }

    /**
     * Can the user open a source's own page (table of all rows)?
     *
     * @param source $source
     * @return bool
     */
    public static function can_view_source(source $source): bool {
        return self::can_manage_source($source)
            || has_capability('local/reportsdash:viewall', \context_system::instance());
    }

    /**
     * Can a dashboard editor put this source in a widget?
     *
     * @param source $source
     * @return bool
     */
    public static function can_use_source(source $source): bool {
        global $USER;
        return self::can_manage_source($source) || $source->get('shared') || (int)$source->get('ownerid') === (int)$USER->id;
    }

    /**
     * Can the user pick this course in a course filter or show a dashboard in it?
     *
     * @param int $courseid
     * @return bool
     */
    public static function can_use_course(int $courseid): bool {
        global $DB;
        if ($courseid == SITEID || has_capability('local/reportsdash:viewall', \context_system::instance())) {
            return true;
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        return $course && can_access_course($course);
    }
}
