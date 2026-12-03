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

use local_reportsdash\local\runner;
use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;

/**
 * Cross-filtering: a value picked in one widget filters the others.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\runner
 */
final class drill_test extends \advanced_testcase {
    /**
     * Picking a course in a chart filters a table and a number tile on the same column, not the chart itself;
     * widgets whose source lacks the column are left alone.
     */
    public function test_cross_filter(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        foreach (['A' => 2, 'B' => 1] as $shortname => $students) {
            $course = $gen->create_course(['shortname' => $shortname]);
            for ($i = 0; $i < $students; $i++) {
                $gen->create_and_enrol($course, 'student');
            }
        }
        $src = new source(0, (object)['name' => 'Enrolments', 'type' => source::TYPE_SQL, 'cachettl' => 0]);
        $src->set_json('config', ['sql' => 'SELECT c.shortname AS course, ue.timecreated AS timeenrolled, 1 AS n
            FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid JOIN {course} c ON c.id = e.courseid']);
        $src->create();
        $other = new source(0, (object)['name' => 'Users', 'type' => source::TYPE_SQL, 'cachettl' => 0]);
        $other->set_json('config', ['sql' => 'SELECT username FROM {user} WHERE deleted = 0']);
        $other->create();
        $dash = new dashboard(0, (object)['name' => 'D']);
        $dash->create();
        $chart = widget_editor::save($dash, null, (object)['type' => 'chart', 'sourceid' => $src->get('id'),
            'dimension' => 'course', 'series' => 'n:sum', 'sort' => 'label_asc']);
        $table = widget_editor::save(new dashboard($dash->get('id')), null, (object)['type' => 'table',
            'sourceid' => $src->get('id')]);
        $kpi = widget_editor::save(new dashboard($dash->get('id')), null, (object)['type' => 'kpi',
            'sourceid' => $src->get('id'), 'kpicolumn' => 'n', 'kpiagg' => 'sum']);
        $users = widget_editor::save(new dashboard($dash->get('id')), null, (object)['type' => 'table',
            'sourceid' => $other->get('id')]);
        $timeline = widget_editor::save(new dashboard($dash->get('id')), null, (object)['type' => 'chart',
            'sourceid' => $src->get('id'), 'dimension' => 'timeenrolled', 'bucket' => 'month', 'series' => 'n:sum']);

        $drill = ['drillcol' => 'course', 'drillval' => 'A', 'drillfrom' => $chart->get('id')];
        $data = runner::widget_data($chart, SITEID, $drill);
        $this->assertSame('course', $data['drill'], 'Bars stand for one course each');
        $this->assertSame(['A', 'B'], $data['labels'], 'The chart the value came from keeps all its bars');
        $this->assertSame(2, runner::widget_data($table, SITEID, $drill)['total']);
        $this->assertEquals(2, runner::widget_data($kpi, SITEID, $drill)['value']);
        $this->assertEquals(3, runner::widget_data($kpi, SITEID, [])['value']);
        $this->assertGreaterThan(2, runner::widget_data($users, SITEID, $drill)['total'], 'No such column: not filtered');
        $this->assertSame('', runner::widget_data($timeline, SITEID, [])['drill'], 'Date buckets cannot be picked');

        // Values come in as text, and junk is ignored.
        $this->assertNull(runner::drill_of(['drillcol' => '', 'drillval' => 'A']));
        $this->assertNull(runner::drill_of(['drillcol' => 'course']));
        $this->assertSame(
            ['column' => 'course', 'value' => 'A', 'from' => 0],
            runner::drill_of(['drillcol' => 'course', 'drillval' => 'A'])
        );
    }
}
