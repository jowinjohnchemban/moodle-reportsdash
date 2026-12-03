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
use local_reportsdash\output\dashboard as dashboard_output;
use local_reportsdash\persistent\dashboard;

/**
 * The Period filter: named periods, custom dates and each dashboard's default.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\runner
 * @covers     \local_reportsdash\output\dashboard
 */
final class period_test extends \advanced_testcase {
    /**
     * Named periods are whole days ending today; all and custom have no range.
     */
    public function test_period_range(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $now = make_timestamp(2026, 3, 15, 14, 30, 0);
        [$start, $end] = runner::period_range('7d', $now);
        $this->assertEquals(make_timestamp(2026, 3, 9, 0, 0, 0), $start);
        $this->assertEquals(make_timestamp(2026, 3, 15, 23, 59, 59), $end);
        [$start] = runner::period_range('30d', $now);
        $this->assertEquals(make_timestamp(2026, 2, 14, 0, 0, 0), $start);
        [$start] = runner::period_range('year', $now);
        $this->assertEquals(make_timestamp(2026, 1, 1, 0, 0, 0), $start);
        $this->assertNull(runner::period_range('all', $now));
        $this->assertNull(runner::period_range('custom', $now));
        $this->assertNull(runner::period_range('bogus', $now));
    }

    /**
     * A named period wins over dates in a data request; all time drops them; custom keeps them.
     */
    public function test_normalise_filters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = runner::normalise_filters(['period' => '7d', 'startdate' => '2020-01-01']);
        $this->assertEquals(runner::period_range('7d'), [$f['starttime'], $f['endtime']]);
        $this->assertArrayNotHasKey('period', $f);
        $f = runner::normalise_filters(['period' => 'all', 'startdate' => '2020-01-01', 'filtercourse' => 4]);
        $this->assertArrayNotHasKey('starttime', $f);
        $this->assertSame(4, $f['courses']);
        $f = runner::normalise_filters(['period' => 'custom', 'startdate' => '2020-01-01']);
        $this->assertEquals(runner::parse_date('2020-01-01'), $f['starttime']);
        $this->assertArrayNotHasKey('endtime', $f);
    }

    /**
     * A dashboard opens with its default period; the request can pick another; dates mean custom.
     */
    public function test_filters_from_request(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $dash = new dashboard(0, (object)['name' => 'D']);
        $dash->set_json('filters', ['daterange' => 1]);
        $dash->set_json('settings', ['period' => '90d']);
        $dash->create();
        $this->assertSame('90d', $dash->get_default_period());

        $f = dashboard_output::filters_from_request($dash, false);
        $this->assertSame('90d', $f['period']);
        $this->assertEquals(runner::period_range('90d'), [$f['starttime'], $f['endtime']]);

        $_GET = ['period' => 'all'];
        $f = dashboard_output::filters_from_request($dash);
        $this->assertSame('all', $f['period']);
        $this->assertArrayNotHasKey('starttime', $f);

        $_GET = ['startdate' => '2026-01-01'];
        $f = dashboard_output::filters_from_request($dash);
        $this->assertSame('custom', $f['period']);
        $this->assertEquals(runner::parse_date('2026-01-01'), $f['starttime']);

        // No date filter: no period at all.
        $dash->set_json('filters', ['daterange' => 0]);
        $_GET = ['period' => '7d'];
        $f = dashboard_output::filters_from_request($dash);
        $this->assertArrayNotHasKey('period', $f);
        $this->assertArrayNotHasKey('starttime', $f);

        // A bad stored period falls back to the default.
        $dash->set_json('settings', ['period' => 'custom']);
        $this->assertSame(runner::DEFAULT_PERIOD, $dash->get_default_period());
        $_GET = [];
    }
}
