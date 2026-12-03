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

use local_reportsdash\external\get_widget_data;
use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\audience;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Running sources and widgets, access rules and the external function.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\runner
 * @covers     \local_reportsdash\local\access
 * @covers     \local_reportsdash\external\get_widget_data
 */
final class runner_test extends \advanced_testcase {
    /**
     * A source counting enrolments per course, a dashboard and a bar chart widget.
     *
     * @param array $dashdata Extra dashboard fields.
     * @return array [source, dashboard, widget]
     */
    protected function make_fixture(array $dashdata = []): array {
        $this->setAdminUser();
        $src = new source(0, (object)['name' => 'Enrolments', 'type' => source::TYPE_SQL, 'cachettl' => 0]);
        $src->set_json('config', ['sql' => 'SELECT c.shortname, COUNT(ue.id) AS enrolments
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
             WHERE 1 = 1 %%FILTER_COURSES:c.id%%
          GROUP BY c.shortname']);
        $src->create();
        $dash = new dashboard(0, (object)(['name' => 'Overview'] + $dashdata));
        $dash->create();
        $w = new widget(0, (object)['dashid' => $dash->get('id'), 'type' => 'chart', 'title' => 'Enrolments',
            'sourceid' => $src->get('id')]);
        $w->set_json('config', ['charttype' => 'bar', 'transform' => ['dimension' => 'shortname',
            'series' => [['column' => 'enrolments', 'agg' => 'sum']], 'sort' => 'label_asc']]);
        $w->create();
        return [$src, $dash, $w];
    }

    /**
     * Widget data reflects the database and the course filter.
     */
    public function test_widget_data(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $c1 = $gen->create_course(['shortname' => 'C1']);
        $c2 = $gen->create_course(['shortname' => 'C2']);
        foreach ([1, 2, 3] as $i) {
            $gen->enrol_user($gen->create_user()->id, $c1->id);
        }
        $gen->enrol_user($gen->create_user()->id, $c2->id);
        [, , $w] = $this->make_fixture();

        $data = runner::widget_data($w, SITEID, []);
        $this->assertSame('chart', $data['type']);
        $this->assertSame(['C1', 'C2'], $data['labels']);
        $this->assertEquals([3, 1], $data['series'][0]['data']);

        $data = runner::widget_data($w, SITEID, ['courses' => $c2->id]);
        $this->assertSame(['C2'], $data['labels']);
    }

    /**
     * Audiences: none means editors only; "all" means anyone with view; roles are checked in the view context.
     */
    public function test_audience(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        [, $dash] = $this->make_fixture();
        $coursectx = \context_course::instance($course->id);

        $this->setUser($student);
        $this->assertFalse(access::can_view_dashboard($dash, $coursectx));

        $role = (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ROLE]));
        $role->set_json('config', ['roleids' => [(int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher'])]]);
        $role->create();
        $this->assertFalse(access::can_view_dashboard($dash, $coursectx));

        $role->set_json('config', ['roleids' => [(int)$DB->get_field('role', 'id', ['shortname' => 'student'])]]);
        $role->update();
        $this->assertTrue(access::can_view_dashboard($dash, $coursectx));
        $this->assertFalse(access::can_edit_dashboard($dash));

        $dash->set('visible', false);
        $dash->update();
        $this->assertFalse(access::can_view_dashboard($dash, $coursectx));
    }

    /**
     * The external function refuses users outside the audience and courses they cannot access.
     */
    public function test_external_access(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $other = $gen->create_course();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        [, $dash, $w] = $this->make_fixture();
        (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ALL]))->create();

        $this->setUser($student);
        $result = get_widget_data::execute($w->get('id'), $course->id, '{}');
        $this->assertSame('chart', json_decode($result['data'], true)['type']);

        try {
            get_widget_data::execute($w->get('id'), $course->id, json_encode(['courses' => $other->id]));
            $this->fail('Course filter for an inaccessible course was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidcoursefilter', $e->errorcode);
        }

        $this->expectException(\moodle_exception::class);
        get_widget_data::execute($w->get('id'), $other->id, '{}');
    }

    /**
     * Cached results are keyed by the final query: different filters do not share an entry.
     */
    public function test_cache_key_scope(): void {
        $this->resetAfterTest();
        [$src] = $this->make_fixture();
        $impl = \local_reportsdash\local\source\base::create($src);
        $vars = runner::context_vars(SITEID);
        $a = $impl->cache_key($vars, ['COURSES' => 2], 10);
        $b = $impl->cache_key($vars, ['COURSES' => 3], 10);
        $c = $impl->cache_key($vars, ['COURSES' => 2], 10);
        $this->assertNotSame($a, $b);
        $this->assertSame($a, $c);
    }

    /**
     * SQL that fails validation cannot be saved.
     */
    public function test_invalid_sql_not_saved(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $src = new source(0, (object)['name' => 'Bad', 'type' => source::TYPE_SQL]);
        $src->set_json('config', ['sql' => 'DELETE FROM {user}']);
        $this->expectException(\core\invalid_persistent_exception::class);
        $src->create();
    }
}
