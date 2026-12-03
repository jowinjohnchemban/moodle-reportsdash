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

use core_user\reportbuilder\datasource\users;
use local_reportsdash\local\dataset;
use local_reportsdash\local\runner;
use local_reportsdash\local\source\reportbuilder;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Report builder custom reports as data sources.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\source\reportbuilder
 * @covers     \local_reportsdash\local\source\reportbuilder_table
 */
final class reportbuilder_source_test extends \advanced_testcase {
    /**
     * A custom report of users with the given columns, wrapped in a source.
     *
     * @param array $columns [uniqueidentifier => aggregation or '']
     * @return source
     */
    protected function make_source(array $columns): source {
        /** @var \core_reportbuilder_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Users', 'source' => users::class, 'default' => false]);
        foreach ($columns as $id => $aggregation) {
            $column = ['reportid' => $report->get('id'), 'uniqueidentifier' => $id];
            if ($aggregation !== '') {
                $column['aggregation'] = $aggregation;
            }
            $generator->create_column($column);
        }
        $src = new source(0, (object)['name' => 'Users', 'type' => source::TYPE_REPORTBUILDER, 'cachettl' => 0]);
        $src->set_json('config', ['reportid' => (int)$report->get('id')]);
        $src->create();
        return $src;
    }

    /**
     * Rows keep raw dates and the report's column headings.
     */
    public function test_rows_and_types(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue(reportbuilder::available());
        $this->getDataGenerator()->create_user(['username' => 'zed']);
        $src = $this->make_source(['user:username' => '', 'user:timecreated' => '']);

        $ds = runner::get_dataset($src, runner::context_vars(SITEID), []);
        $names = $ds->column_names();
        $this->assertCount(2, $names);
        $this->assertSame(dataset::TYPE_TEXT, $ds->type_of($names[0]));
        $this->assertSame(dataset::TYPE_TIMESTAMP, $ds->type_of($names[1]));
        $usernames = array_column($ds->rows, $names[0]);
        $this->assertContains('zed', $usernames);
        foreach ($ds->rows as $row) {
            $this->assertIsInt($row[$names[1]]);
        }
        $this->assertSame([], \local_reportsdash\local\source\base::create($src)->get_used_filters());
    }

    /**
     * Aggregated columns become numbers a chart can use.
     */
    public function test_aggregation_in_widget(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['a', 'b', 'c'] as $name) {
            $this->getDataGenerator()->create_user(['username' => 'u' . $name, 'city' => $name === 'c' ? 'Paris' : 'Lima']);
        }
        $src = $this->make_source(['user:city' => '', 'user:username' => 'count']);
        $ds = runner::get_dataset($src, runner::context_vars(SITEID), []);
        [$city, $count] = $ds->column_names();
        $this->assertSame(dataset::TYPE_INT, $ds->type_of($count));

        $dash = new dashboard(0, (object)['name' => 'Users']);
        $dash->create();
        $w = new widget(0, (object)['dashid' => $dash->get('id'), 'type' => 'chart', 'title' => 'Cities',
            'sourceid' => $src->get('id')]);
        $w->set_json('config', ['charttype' => 'bar', 'transform' => ['dimension' => $city,
            'series' => [['column' => $count, 'agg' => 'sum']], 'sort' => 'label_asc']]);
        $w->create();
        $data = runner::widget_data($w, SITEID, []);
        $byname = array_combine($data['labels'], $data['series'][0]['data']);
        $this->assertEquals(2, $byname['Lima']);
        $this->assertEquals(1, $byname['Paris']);
    }

    /**
     * A deleted report gives a clear error, and a source needs a report.
     */
    public function test_missing_report(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $src = $this->make_source(['user:username' => '']);
        \core_reportbuilder\local\models\report::get_record(['id' => $src->get_reportid()])->delete();
        try {
            runner::get_dataset($src, runner::context_vars(SITEID), []);
            $this->fail('Expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('reportmissing', $e->errorcode);
        }

        $bad = new source(0, (object)['name' => 'Bad', 'type' => source::TYPE_REPORTBUILDER]);
        $bad->set_json('config', ['reportid' => 0]);
        $this->assertFalse($bad->is_valid());
    }
}
