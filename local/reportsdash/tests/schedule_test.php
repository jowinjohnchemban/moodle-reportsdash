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
use local_reportsdash\local\scheduler;
use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\audience;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\schedule;
use local_reportsdash\persistent\source;

/**
 * Scheduled emails.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\scheduler
 * @covers     \local_reportsdash\persistent\schedule
 */
final class schedule_test extends \advanced_testcase {
    /**
     * A dashboard everyone may view, with a number tile counting the viewer's own courses and a table.
     *
     * @return dashboard
     */
    protected function make_dashboard(): dashboard {
        $this->setAdminUser();
        $src = new source(0, (object)['name' => 'Mine', 'type' => source::TYPE_SQL, 'cachettl' => 0]);
        $src->set_json('config', ['sql' => 'SELECT c.shortname FROM {course} c JOIN {enrol} e ON e.courseid = c.id
            JOIN {user_enrolments} ue ON ue.enrolid = e.id WHERE ue.userid = %%USERID%%']);
        $src->create();
        $dash = new dashboard(0, (object)['name' => 'Weekly']);
        $dash->create();
        (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ALL]))->create();
        widget_editor::save($dash, null, (object)['title' => 'My courses', 'type' => 'kpi', 'sourceid' => $src->get('id'),
            'kpicolumn' => 'shortname', 'kpiagg' => 'count']);
        widget_editor::save(new dashboard($dash->get('id')), null, (object)['title' => 'List', 'type' => 'table',
            'sourceid' => $src->get('id')]);
        return new dashboard($dash->get('id'));
    }

    /**
     * Next run times in the server timezone.
     */
    public function test_next_run(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        // Wednesday 2026-03-11 10:30.
        $now = make_timestamp(2026, 3, 11, 10, 30);
        $s = new schedule(0, (object)['dashid' => 1, 'frequency' => 'daily', 'hour' => 7]);
        $this->assertSame(make_timestamp(2026, 3, 12, 7), $s->compute_next_run($now));
        $s->set('hour', 11);
        $this->assertSame(make_timestamp(2026, 3, 11, 11), $s->compute_next_run($now));

        $s->set('frequency', 'weekly');
        $s->set('weekday', 1);
        $this->assertSame(make_timestamp(2026, 3, 16, 11), $s->compute_next_run($now), 'Next Monday');
        $s->set('weekday', 3);
        $this->assertSame(make_timestamp(2026, 3, 11, 11), $s->compute_next_run($now), 'Today, later');
        $s->set('weekday', 0);
        $this->assertSame(make_timestamp(2026, 3, 15, 11), $s->compute_next_run($now), 'Sunday');

        $s->set('frequency', 'monthly');
        $s->set('monthday', 5);
        $this->assertSame(make_timestamp(2026, 4, 5, 11), $s->compute_next_run($now));
        $s->set('monthday', 28);
        $this->assertSame(make_timestamp(2026, 3, 28, 11), $s->compute_next_run($now));

        $s->set('frequency', 'weekly');
        $this->assertSame(make_timestamp(2026, 3, 4, 10, 30), $s->period_start($now));
    }

    /**
     * Each recipient gets their own data; people who cannot view the dashboard, or are suspended, get nothing;
     * only those who may export get the CSV files.
     */
    public function test_send(): void {
        global $DB;
        $this->resetAfterTest();
        $dash = $this->make_dashboard();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['shortname' => 'Mine1']);
        $viewer = $gen->create_and_enrol($course, 'student');
        $suspended = $gen->create_user(['suspended' => 1]);
        $blocked = $gen->create_user();
        $roleid = $gen->create_role();
        assign_capability('local/reportsdash:view', CAP_PROHIBIT, $roleid, \context_system::instance()->id);
        role_assign($roleid, $blocked->id, \context_system::instance()->id);

        $s = new schedule(0, (object)['dashid' => $dash->get('id'), 'frequency' => 'daily', 'daterange' => 'all']);
        $s->set_recipient_ids([get_admin()->id, $viewer->id, $suspended->id, $blocked->id]);
        $s->create();

        $sink = $this->redirectEmails();
        $this->assertSame(2, scheduler::send($s, time()));
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(2, $messages);
        $byto = array_column($messages, null, 'to');
        $this->assertArrayHasKey($viewer->email, $byto);
        $this->assertStringContainsString('My courses: 1', quoted_printable_decode($byto[$viewer->email]->body));
        $this->assertStringContainsString('Weekly', $byto[$viewer->email]->subject);
        $this->assertSame(get_admin()->id, $GLOBALS['USER']->id, 'The current user is restored');

        // Admin may export: CSV files in a zip. The student may not.
        $context = \context_system::instance();
        $email = scheduler::build($s, $dash, SITEID, $context, time());
        $this->assertFileExists($email['attachment']);
        $files = get_file_packer('application/zip')->list_files($email['attachment']);
        $this->assertSame(['01-My courses.csv', '02-List.csv'], array_column($files, 'pathname'));
        $this->setUser($viewer);
        $this->assertArrayNotHasKey('attachment', scheduler::build($s, $dash, SITEID, $context, time()));
        $this->assertStringContainsString('Mine1', scheduler::csv(
            \local_reportsdash\persistent\widget::get_record(['dashid' => $dash->get('id'), 'type' => 'table']),
            SITEID,
            []
        ));
    }

    /**
     * Due schedules are sent and moved to their next run.
     */
    public function test_run_due(): void {
        $this->resetAfterTest();
        $dash = $this->make_dashboard();
        $now = time();
        $due = new schedule(0, (object)['dashid' => $dash->get('id'), 'frequency' => 'daily', 'nextrun' => $now - 60]);
        $due->set_recipient_ids([get_admin()->id]);
        $due->create();
        $later = new schedule(0, (object)['dashid' => $dash->get('id'), 'frequency' => 'daily', 'nextrun' => $now + 3600]);
        $later->set_recipient_ids([get_admin()->id]);
        $later->create();

        $sink = $this->redirectEmails();
        $this->assertSame(1, scheduler::run_due($now));
        $sink->close();
        $due = new schedule($due->get('id'));
        $this->assertSame($now, (int)$due->get('lastrun'));
        $this->assertGreaterThan($now, (int)$due->get('nextrun'));
        $this->assertSame(0, (int)(new schedule($later->get('id')))->get('lastrun'));

        // Deleting the dashboard deletes its schedules.
        $dash->delete();
        $this->assertSame(0, schedule::count_records());
    }

    /**
     * Deleting a user's data takes them off recipient lists.
     */
    public function test_privacy(): void {
        $this->resetAfterTest();
        $dash = $this->make_dashboard();
        $user = $this->getDataGenerator()->create_user();
        $s = new schedule(0, (object)['dashid' => $dash->get('id')]);
        $s->set_recipient_ids([get_admin()->id, $user->id]);
        $s->create();

        $contexts = privacy\provider::get_contexts_for_userid($user->id)->get_contextids();
        $this->assertContains((string)\context_system::instance()->id, array_map('strval', $contexts));
        $list = new \core_privacy\local\request\approved_contextlist(
            $user,
            'local_reportsdash',
            [\context_system::instance()->id]
        );
        privacy\provider::delete_data_for_user($list);
        $this->assertSame([(int)get_admin()->id], (new schedule($s->get('id')))->get_recipient_ids());
    }
}
