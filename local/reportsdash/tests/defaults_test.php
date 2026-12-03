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

use local_reportsdash\local\access;
use local_reportsdash\local\defaults;
use local_reportsdash\local\runner;
use local_reportsdash\local\transfer;
use local_reportsdash\persistent\dashboard;

/**
 * Dashboards that are ready on install.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\defaults
 */
final class defaults_test extends \advanced_testcase {
    /**
     * The install made them; who sees which, where.
     */
    public function test_ready_on_install(): void {
        $this->resetAfterTest();
        $this->assertSame(0, defaults::install(), 'Made on install already');
        $names = array_map(fn($d) => $d->get('name'), dashboard::get_records([], 'name'));
        $this->assertSame(['Course overview', 'My learning', 'Site overview'], array_values($names));

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student');
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);
        $coursectx = \context_course::instance($course->id);
        $sysctx = \context_system::instance();
        $titles = fn(array $dashes) => array_map(fn($d) => $d->get('name'), $dashes);

        // The course overview is offered in every course, to teachers.
        $this->assertSame(['Course overview'], $titles(access::dashboards_for($coursectx, (int)$teacher->id)));
        $this->assertSame([], $titles(access::dashboards_for($coursectx, (int)$student->id)));
        // On the site: learners get their own dashboard, managers the site overview as well.
        $this->assertSame(['My learning'], $titles(access::dashboards_for($sysctx, (int)$student->id)));
        $this->assertContains('Site overview', $titles(access::dashboards_for($sysctx, (int)$manager->id)));

        // Every widget loads, with the course's own data in a course.
        $this->setUser($teacher);
        $overview = access::dashboards_for($coursectx, (int)$teacher->id)[0];
        $this->assertTrue($overview->is_in_courses());
        foreach ($overview->get_placed_widgets() as $p) {
            $data = runner::widget_data($p['widget'], (int)$course->id, []);
            $this->assertSame($p['widget']->get('type'), $data['type'], $p['widget']->get('title'));
        }

        // One an admin deletes stays deleted.
        $this->setAdminUser();
        dashboard::get_record(['name' => 'Site overview'])->delete();
        $this->assertSame(0, defaults::install());
        $this->assertFalse(dashboard::record_exists_select('name = ?', ['Site overview']));
    }

    /**
     * The trusted path takes the plugin's pre-built reports only, never SQL from a file.
     */
    public function test_install_refuses_sql(): void {
        $this->resetAfterTest();
        $data = transfer::templates(false)['site_overview']['data'];
        $data['sources'][0] = ['key' => $data['sources'][0]['key'], 'type' => 'sql', 'config' => ['sql' => 'SELECT 1']];
        $this->expectException(\moodle_exception::class);
        transfer::install($data, \context_system::instance(), 'X', 2);
    }
}
