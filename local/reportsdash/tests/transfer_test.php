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

use local_reportsdash\local\builtin\registry;
use local_reportsdash\local\runner;
use local_reportsdash\local\transfer;
use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Dashboard export, import and templates.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\transfer
 */
final class transfer_test extends \advanced_testcase {
    /**
     * A dashboard with an SQL chart, a pre-built table and a text widget.
     *
     * @return array [dashboard, sql source]
     */
    protected function make_dashboard(): array {
        $this->setAdminUser();
        $sql = new source(0, (object)['name' => 'Courses', 'type' => source::TYPE_SQL, 'shared' => 1]);
        $sql->set_json('config', ['sql' => 'SELECT shortname, 1 AS n FROM {course}']);
        $sql->create();
        $dash = new dashboard(0, (object)['name' => 'Original']);
        $dash->set_json('filters', ['daterange' => 1, 'course' => 1]);
        $dash->create();
        widget_editor::save($dash, null, (object)['title' => 'Chart', 'type' => 'chart', 'sourceid' => $sql->get('id'),
            'charttype' => 'line', 'dimension' => 'shortname', 'series' => 'n:sum:Courses', 'w' => 8, 'h' => 5]);
        $builtins = registry::sources_for('courses_overview');
        $built = reset($builtins);
        widget_editor::save(new dashboard($dash->get('id')), null, (object)['title' => 'List', 'type' => 'table',
            'sourceid' => $built->get('id'), 'w' => 4, 'h' => 5]);
        widget_editor::save(new dashboard($dash->get('id')), null, (object)['title' => 'Note', 'type' => 'text',
            'text_editor' => ['text' => '<p>Hello</p>', 'format' => FORMAT_HTML], 'w' => 12, 'h' => 2]);
        return [new dashboard($dash->get('id')), $sql];
    }

    /**
     * Shape of a dashboard for comparison: widgets with their config and place.
     *
     * @param dashboard $dash
     * @return array
     */
    protected function shape(dashboard $dash): array {
        $out = [];
        foreach ($dash->get_placed_widgets() as $p) {
            $out[] = [$p['widget']->get('type'), $p['widget']->get('title'), (int)$p['widget']->get('sourceid'),
                $p['widget']->get_json('config'), $p['x'], $p['y'], $p['w'], $p['h']];
        }
        return $out;
    }

    /**
     * Export then import gives the same dashboard, reusing the existing sources.
     */
    public function test_round_trip(): void {
        $this->resetAfterTest();
        [$dash] = $this->make_dashboard();
        $sources = source::count_records();

        $json = json_encode(transfer::export($dash));
        $copy = transfer::import(transfer::parse($json), \context_system::instance(), 'Copy');

        $this->assertSame('Copy', $copy->get('name'));
        $this->assertSame($sources, source::count_records(), 'Sources are reused');
        $this->assertSame($this->shape($dash), $this->shape($copy));
        $this->assertSame(['daterange' => 1, 'course' => 1], $copy->get_json('filters'));

        // Into a course: the course filter is off, the dashboard belongs to the course.
        $course = $this->getDataGenerator()->create_course();
        $incourse = transfer::import(transfer::parse($json), \context_course::instance($course->id));
        $this->assertSame('Original', $incourse->get('name'));
        $this->assertSame((int)$course->id, $incourse->get_courseid());
        $this->assertSame(0, $incourse->get_json('filters')['course']);
    }

    /**
     * A new SQL source needs the SQL permission; a failed import leaves nothing behind.
     */
    public function test_import_needs_permission_and_rolls_back(): void {
        $this->resetAfterTest();
        // The import rolls its own transaction back, which cannot happen inside the test's transaction.
        $this->preventResetByRollback();
        [$dash] = $this->make_dashboard();
        $data = transfer::export($dash);
        $data['sources'][0]['config']['sql'] = 'SELECT id FROM {user}';

        $teacher = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/reportsdash:manageowndashboards', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $teacher->id, \context_system::instance()->id);
        $this->setUser($teacher);
        $before = [dashboard::count_records(), widget::count_records(), source::count_records()];
        try {
            transfer::import($data, \context_system::instance());
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('importsourcedenied', $e->errorcode);
        }
        $this->assertSame($before, [dashboard::count_records(), widget::count_records(), source::count_records()]);

        // The admin may create it.
        $this->setAdminUser();
        transfer::import($data, \context_system::instance());
        $this->assertSame($before[2] + 1, source::count_records());
    }

    /**
     * Someone who may only use a shared SQL source exports it without its query, and can still
     * import the file on the same site.
     */
    public function test_export_hides_sql_from_non_managers(): void {
        $this->resetAfterTest();
        [$dash, $sql] = $this->make_dashboard();
        $teacher = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/reportsdash:managedashboards', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $teacher->id, \context_system::instance()->id);
        $this->setUser($teacher);

        $data = transfer::export($dash);
        $exported = array_column($data['sources'], null, 'id');
        $this->assertArrayNotHasKey('config', $exported[$sql->get('id')]);
        $this->assertStringNotContainsString('FROM {course}', json_encode($data));

        $copy = transfer::import(transfer::parse(json_encode($data)), \context_system::instance());
        $this->assertSame($this->shape($dash), $this->shape($copy));
    }

    /**
     * Files that are not dashboards are refused.
     */
    public function test_parse_invalid(): void {
        $this->expectException(\moodle_exception::class);
        transfer::parse('{"format": "something else"}');
    }

    /**
     * Every template imports where it is meant to be used, and all its widgets load.
     */
    public function test_templates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $site = transfer::templates(false);
        $incourse = transfer::templates(true);
        $this->assertArrayHasKey('site_overview', $site);
        $this->assertArrayNotHasKey('course_overview', $site);
        $this->assertArrayHasKey('course_overview', $incourse);
        $this->assertArrayHasKey('learner_dashboard', $incourse);
        $this->assertArrayHasKey('learner_dashboard', $site);

        // As the build_stats task does on a new site, where the activity reports come after install.
        \local_reportsdash\local\builtin\registry::install_sources();
        $sources = source::count_records();
        foreach (
            [[$site, \context_system::instance(), SITEID], [$incourse, \context_course::instance($course->id),
                (int)$course->id]] as [$templates, $context, $courseid]
        ) {
            foreach ($templates as $key => $template) {
                $dash = transfer::import($template['data'], $context, $template['name']);
                $this->assertSame($template['name'], $dash->get('name'));
                $placed = $dash->get_placed_widgets();
                $this->assertCount(count($template['data']['widgets']), $placed, $key);
                foreach ($placed as $p) {
                    $data = runner::widget_data($p['widget'], $courseid, ['startdate' => '2020-01-01']);
                    $this->assertSame($p['widget']->get('type'), $data['type'], $key . ': ' . $p['widget']->get('title'));
                }
            }
        }
        $this->assertSame($sources, source::count_records(), 'Templates use the installed pre-built sources');
    }
}
