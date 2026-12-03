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

/**
 * Dashboards that are ready the moment the plugin is installed, so nobody has to build one
 * before seeing their data: a site overview for managers, a course overview that teachers find
 * in every course, and a learner dashboard for everyone.
 *
 * Each is made once. One that an admin deletes is not made again.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class defaults {
    /** Template => who sees it (role archetypes, or 'all') and whether it is offered in every course. */
    const DASHBOARDS = [
        'site_overview' => ['audience' => ['manager'], 'incourses' => false],
        'course_overview' => ['audience' => ['manager', 'editingteacher', 'teacher'], 'incourses' => true],
        'learner_dashboard' => ['audience' => 'all', 'incourses' => false],
    ];

    /**
     * Make the default dashboards that have not been made yet.
     *
     * @return int Dashboards made.
     */
    public static function install(): int {
        global $DB;
        $done = array_filter(explode(',', (string)get_config('local_reportsdash', 'defaultsmade')));
        $templates = transfer::templates(false) + transfer::templates(true);
        $admin = get_admin();
        $made = 0;
        foreach (self::DASHBOARDS as $key => $spec) {
            if (in_array($key, $done, true) || !isset($templates[$key])) {
                continue;
            }
            $dash = transfer::install(
                $templates[$key]['data'],
                \context_system::instance(),
                $templates[$key]['name'],
                $admin ? (int)$admin->id : 0
            );
            if ($spec['incourses']) {
                $dash->set_json('settings', ['incourses' => 1] + $dash->get_json('settings'));
                $dash->update();
            }
            if ($spec['audience'] === 'all') {
                (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ALL]))->create();
            } else {
                [$in, $params] = $DB->get_in_or_equal($spec['audience']);
                $aud = new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ROLE]);
                $aud->set_json('config', ['roleids' => array_map(
                    'intval',
                    array_values($DB->get_fieldset_select('role', 'id', "archetype $in", $params))
                )]);
                $aud->create();
            }
            $done[] = $key;
            $made++;
        }
        set_config('defaultsmade', implode(',', $done), 'local_reportsdash');
        return $made;
    }
}
