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

use local_reportsdash\local\stats;

/**
 * Daily activity summary.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\stats
 * @covers     \local_reportsdash\privacy\provider
 */
final class stats_test extends \advanced_testcase {
    /**
     * A row in the standard log.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $time
     * @param int|null $realuserid
     */
    protected function log(int $userid, int $courseid, int $time, ?int $realuserid = null): void {
        global $DB;
        $context = $courseid ? \context_course::instance($courseid) : \context_system::instance();
        $DB->insert_record('logstore_standard_log', (object)[
            'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
            'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
            'contextlevel' => $context->contextlevel, 'contextinstanceid' => $context->instanceid,
            'userid' => $userid, 'courseid' => $courseid, 'anonymous' => 0, 'timecreated' => $time,
            'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => $realuserid,
        ]);
    }

    /**
     * Events and time spent per user and course; gaps over the timeout and "log in as" are left out.
     */
    public function test_build_day(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        $gen = $this->getDataGenerator();
        $c1 = $gen->create_course();
        $c2 = $gen->create_course();
        $u1 = $gen->create_user();
        $u2 = $gen->create_user();
        $admin = get_admin();

        $day = stats::day_start(make_timestamp(2026, 3, 10, 12));
        $this->assertSame(make_timestamp(2026, 3, 10), $day);
        $this->log($u1->id, $c1->id, $day + 100);
        $this->log($u1->id, $c1->id, $day + 400);
        $this->log($u1->id, $c2->id, $day + 1000);
        $this->log($u1->id, $c2->id, $day + 1000 + 3600);
        $this->log($u2->id, $c1->id, $day + 500);
        $this->log($u2->id, $c1->id, $day + 600, (int)$admin->id);
        $this->log($u2->id, $c1->id, stats::add_days($day, 1) + 5);

        set_config('statsbackfill', 1, 'local_reportsdash');
        $now = stats::add_days($day, 1) + 3600;
        $this->assertSame(1, stats::build($now));
        $this->assertSame(0, stats::build($now), 'Days already done are not redone');

        $get = function ($userid, $courseid) use ($DB, $day) {
            return $DB->get_record(stats::TABLE, ['day' => $day, 'userid' => $userid, 'courseid' => $courseid]);
        };
        // The gap from 400 to 1000 counts towards course 1, where the user was.
        $this->assertEquals(2, $get($u1->id, $c1->id)->events);
        $this->assertEquals(900, $get($u1->id, $c1->id)->timespent);
        $this->assertEquals(2, $get($u1->id, $c2->id)->events);
        $this->assertEquals(0, $get($u1->id, $c2->id)->timespent);
        $this->assertEquals(1, $get($u2->id, $c1->id)->events);
        $this->assertSame(3, $DB->count_records(stats::TABLE));

        // Rebuilding a day replaces its rows.
        $this->assertSame(3, stats::build_day($day));
        $this->assertSame(3, $DB->count_records(stats::TABLE));
        $this->assertSame([$day, $day], stats::range());
    }

    /**
     * The summary is pending until made, ready when at most a night behind, pending again when further behind.
     */
    public function test_is_pending(): void {
        $this->resetAfterTest();
        $now = make_timestamp(2026, 3, 10, 12);
        $today = stats::day_start($now);
        set_config('statsbackfill', 3, 'local_reportsdash');
        $this->assertTrue(stats::is_pending($now));
        $this->assertSame(3, stats::days_to_build($now));
        stats::build($now);
        $this->assertFalse(stats::is_pending($now));
        $this->assertSame(0, stats::days_to_build($now));
        // The next morning, before the nightly run: still fine.
        $this->assertFalse(stats::is_pending(stats::add_days($now, 1)));
        // Two nights missed: catching up.
        $this->assertTrue(stats::is_pending(stats::add_days($now, 2)));
        $this->assertSame($today, (int)get_config('local_reportsdash', 'statsnextday'));
    }

    /**
     * The summary is exported per course and deleted with the user.
     */
    public function test_privacy(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach ([$user, $other] as $u) {
            $DB->insert_record(stats::TABLE, ['day' => 86400, 'courseid' => $course->id, 'userid' => $u->id,
                'events' => 3, 'timespent' => 120]);
        }
        $DB->insert_record(stats::TABLE, ['day' => 86400, 'courseid' => 0, 'userid' => $user->id, 'events' => 1,
            'timespent' => 0]);

        $coursectx = \context_course::instance($course->id);
        $contexts = privacy\provider::get_contexts_for_userid($user->id)->get_contextids();
        $this->assertContains((string)$coursectx->id, array_map('strval', $contexts));
        $this->assertContains((string)\context_system::instance()->id, array_map('strval', $contexts));

        $list = new \core_privacy\local\request\approved_contextlist($user, 'local_reportsdash', [$coursectx->id]);
        privacy\provider::export_user_data($list);
        $writer = \core_privacy\local\request\writer::with_context($coursectx);
        $this->assertTrue($writer->has_any_data());

        privacy\provider::delete_data_for_user($list);
        $this->assertFalse($DB->record_exists(stats::TABLE, ['userid' => $user->id, 'courseid' => $course->id]));
        $this->assertTrue($DB->record_exists(stats::TABLE, ['userid' => $user->id, 'courseid' => 0]));
        $this->assertTrue($DB->record_exists(stats::TABLE, ['userid' => $other->id]));
    }
}
