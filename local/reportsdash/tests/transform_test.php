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

use local_reportsdash\local\dataset;
use local_reportsdash\local\transform;

/**
 * Dataset and transform tests.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\transform
 * @covers     \local_reportsdash\local\dataset
 */
final class transform_test extends \basic_testcase {
    /**
     * Six rows over four days (one empty), two courses.
     *
     * @return dataset
     */
    protected function sample(): dataset {
        $t0 = strtotime('2026-01-01 10:00 UTC');
        $rows = [];
        foreach ([0, 0, 1, 3, 3, 3] as $i => $day) {
            $rows[] = ['timecreated' => $t0 + $day * DAYSECS, 'course' => $i % 2 ? 'A' : 'B', 'grade' => $i + 1];
        }
        return dataset::from_rows($rows);
    }

    /**
     * Types are inferred.
     */
    public function test_types(): void {
        $ds = $this->sample();
        $this->assertSame(dataset::TYPE_TIMESTAMP, $ds->type_of('timecreated'));
        $this->assertSame(dataset::TYPE_TEXT, $ds->type_of('course'));
        $this->assertSame(dataset::TYPE_INT, $ds->type_of('grade'));
    }

    /**
     * Day buckets with gap filling.
     */
    public function test_bucket_fill(): void {
        $r = (new transform(['dimension' => 'timecreated', 'bucket' => 'day',
            'series' => [['column' => 'grade', 'agg' => 'count']]]))->apply($this->sample());
        $this->assertSame(['2026-01-01', '2026-01-02', '2026-01-03', '2026-01-04'], $r['labels']);
        $this->assertEquals([2, 1, 0, 3], $r['series'][0]['data']);
    }

    /**
     * Group, sum and sort by value.
     */
    public function test_group_sort(): void {
        $r = (new transform(['dimension' => 'course', 'series' => [['column' => 'grade', 'agg' => 'sum']],
            'sort' => 'value_desc']))->apply($this->sample());
        $this->assertSame(['A', 'B'], $r['labels']);
        $this->assertEquals([12, 9], $r['series'][0]['data']);
    }

    /**
     * Pivot one series per course; empty cells of a sum are zero.
     */
    public function test_pivot(): void {
        $r = (new transform(['dimension' => 'timecreated', 'bucket' => 'day', 'splitby' => 'course',
            'series' => [['column' => 'grade', 'agg' => 'sum']]]))->apply($this->sample());
        $this->assertCount(2, $r['series']);
        $this->assertSame('B', $r['series'][0]['label']);
        $this->assertEquals([1, 3, 0, 5], $r['series'][0]['data']);
        $this->assertEquals([2, 0, 0, 10], $r['series'][1]['data']);
    }

    /**
     * Limit with "Other".
     */
    public function test_limit_other(): void {
        $r = (new transform(['dimension' => 'grade', 'series' => [['column' => 'grade', 'agg' => 'count']],
            'sort' => 'label_asc', 'limit' => 2, 'other' => true], null, 'Other'))->apply($this->sample());
        $this->assertSame(['1', '2', 'Other'], $r['labels']);
        $this->assertEquals([1, 1, 4], $r['series'][0]['data']);
    }

    /**
     * No config: one point per row, every numeric column.
     */
    public function test_passthrough(): void {
        $r = (new transform([]))->apply($this->sample());
        $this->assertCount(6, $r['labels']);
        $this->assertSame('grade', $r['series'][0]['column']);
    }

    /**
     * KPI aggregate.
     */
    public function test_aggregate_all(): void {
        $this->assertEquals(3.5, transform::aggregate_all($this->sample(), 'grade', 'avg'));
        $this->assertEquals(6, transform::aggregate_all($this->sample(), 'grade', 'count'));
        $this->assertEquals(1, transform::aggregate_all($this->sample(), 'grade', 'none'));
    }
}
