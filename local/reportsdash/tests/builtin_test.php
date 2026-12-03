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
use local_reportsdash\local\dataset;
use local_reportsdash\local\runner;
use local_reportsdash\local\stats;
use local_reportsdash\persistent\source;

/**
 * Pre-built reports.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\builtin\registry
 * @covers     \local_reportsdash\local\builtin\report
 * @covers     \local_reportsdash\local\source\builtin
 */
final class builtin_test extends \advanced_testcase {
    /**
     * The source made for a report on install.
     *
     * @param string $key
     * @return source
     */
    protected function source(string $key): source {
        $sources = registry::sources_for($key);
        if (!$sources) {
            return registry::make_source($key);
        }
        return reset($sources);
    }

    /**
     * Rows of a report, keyed by the value of one column.
     *
     * @param string $key
     * @param int $courseid
     * @param string $by
     * @param array $filters
     * @return array
     */
    protected function rows(string $key, int $courseid, string $by, array $filters = []): array {
        $ds = runner::get_dataset($this->source($key), runner::context_vars($courseid, $filters), $filters, 0);
        return array_column($ds->rows, null, $by);
    }

    /**
     * A course with completion, two students and a teacher.
     *
     * @return array [course, student1, student2, teacher]
     */
    protected function course_with_users(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['shortname' => 'C1', 'enablecompletion' => 1]);
        $s1 = $gen->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'One']);
        $s2 = $gen->create_and_enrol($course, 'student', ['firstname' => 'Bob', 'lastname' => 'Two']);
        $t = $gen->create_and_enrol($course, 'editingteacher');
        return [$course, $s1, $s2, $t];
    }

    /**
     * Every report runs on this database, site-wide and in a course, and gives its declared columns.
     */
    public function test_every_report_runs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->course_with_users();
        foreach (registry::all() as $key => $report) {
            $this->assertTrue($report->is_available(), $key);
            $this->assertNotEmpty($report->get_name());
            $this->assertNotEmpty($report->get_description());
            $this->assertContains($report->get_group(), registry::GROUPS);
            foreach ([SITEID, (int)$course->id] as $courseid) {
                $filters = ['STARTTIME' => 1, 'ENDTIME' => time() + DAYSECS, 'COURSES' => $course->id];
                $ds = runner::get_dataset($this->source($key), runner::context_vars($courseid), $filters, 0);
                $this->assertSame(array_keys($report->get_column_types()), $ds->column_names(), $key);
                foreach ($report->get_column_types() as $name => $type) {
                    $this->assertSame($type, $ds->type_of($name), "{$key}.{$name}");
                }
            }
        }
    }

    /**
     * Install makes one shared source per report, once.
     */
    public function test_install_sources(): void {
        $this->resetAfterTest();
        // On a new site this plugin installs before the standard log, so the activity reports may
        // be made only now (the build_stats task does this); after that there is nothing left to make.
        registry::install_sources();
        $this->assertSame(0, registry::install_sources());
        $this->assertSame(count(registry::REPORTS), source::count_records(['type' => source::TYPE_BUILTIN]));
        $src = $this->source('courses_overview');
        $this->assertTrue((bool)$src->get('shared'));
        $this->assertSame('courses_overview', $src->get_builtin());

        // A source an admin deletes is not made again.
        $src->delete();
        $this->assertSame(0, registry::install_sources());
        $this->assertSame([], registry::sources_for('courses_overview'));

        $bad = new source(0, (object)['name' => 'Bad', 'type' => source::TYPE_BUILTIN]);
        $bad->set_json('config', ['report' => 'nope']);
        $this->assertFalse($bad->is_valid());
    }

    /**
     * Course reports: overview, completion and enrolments, site-wide and limited to a course.
     */
    public function test_course_reports(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $s1] = $this->course_with_users();
        $other = $this->getDataGenerator()->create_course(['shortname' => 'C2']);
        $DB->insert_record('course_completions', ['userid' => $s1->id, 'course' => $course->id,
            'timeenrolled' => time(), 'timestarted' => time(), 'timecompleted' => time(), 'reaggregate' => 0]);

        $rows = $this->rows('courses_overview', SITEID, 'course');
        $this->assertEquals(3, $rows['C1']['enrolled']);
        $this->assertEquals(0, $rows['C2']['enrolled']);
        $this->assertSame(['C1'], array_keys($this->rows('courses_overview', (int)$course->id, 'course')));
        $this->assertSame(['C2'], array_keys($this->rows('courses_overview', SITEID, 'course', ['COURSES' => $other->id])));

        $rows = $this->rows('course_completion', SITEID, 'course');
        $this->assertSame(['C1'], array_keys($rows), 'Only courses with completion tracking');
        $this->assertSame(3, $rows['C1']['enrolled']);
        $this->assertSame(1, $rows['C1']['completed']);
        $this->assertEqualsWithDelta(33.3, $rows['C1']['completion_rate'], 0.05);

        $ds = runner::get_dataset($this->source('enrolments'), runner::context_vars(SITEID), [], 0);
        $this->assertSame(3, array_sum(array_column($ds->rows, 'enrolments')));
        $this->assertSame(stats::day_start(time()), $ds->rows[0]['day']);
        $this->assertSame(dataset::TYPE_TIMESTAMP, $ds->type_of('day'));
    }

    /**
     * Learner reports: progress counts only students, grades fall in bands, and "My courses" shows
     * only the viewer's own courses and grades they may see.
     */
    public function test_learner_reports(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $s1, $s2] = $this->course_with_users();
        $gen = $this->getDataGenerator();
        $page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $cm = get_coursemodule_from_instance('page', $page->id);
        $completion = new \completion_info($course);
        $completion->update_state($cm, COMPLETION_COMPLETE, $s1->id);

        $rows = $this->rows('learner_progress', (int)$course->id, 'learner');
        $this->assertCount(2, $rows, 'Students only');
        $ann = $rows[fullname($s1)];
        $this->assertSame(1, $ann['completed']);
        $this->assertSame(2, $ann['activities']);
        $this->assertSame(50, $ann['progress']);

        // Course totals of 95% and 42%.
        $item = \grade_item::fetch_course_item($course->id);
        $item->update_final_grade($s1->id, 95, 'test');
        $item->update_final_grade($s2->id, 42, 'test');
        $rows = $this->rows('grade_distribution', (int)$course->id, 'grade_band');
        $this->assertSame(['40-49%', '90-100%'], array_keys($rows));
        $this->assertSame(1, $rows['90-100%']['learners']);

        $this->setUser($s1);
        $rows = $this->rows('my_courses', SITEID, 'course');
        $this->assertSame(['C1'], array_keys($rows));
        $this->assertSame(50, $rows['C1']['progress']);
        $this->assertEqualsWithDelta(95.0, $rows['C1']['grade'], 0.01);
        // A hidden grade is not shown to the learner.
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $s1->id]);
        $grade->set_hidden(1);
        \cache_helper::purge_by_definition('local_reportsdash', 'results');
        $rows = $this->rows('my_courses', SITEID, 'course');
        $this->assertNull($rows['C1']['grade']);
        $this->setUser($s2);
        $this->assertSame(0, $this->rows('my_courses', SITEID, 'course')['C1']['progress']);
    }

    /**
     * Activity reports read the summary table.
     */
    public function test_activity_reports(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $s1, $s2] = $this->course_with_users();
        $day = stats::day_start(time()) - 2 * DAYSECS;
        $DB->insert_records(stats::TABLE, [
            ['day' => $day, 'courseid' => $course->id, 'userid' => $s1->id, 'events' => 10, 'timespent' => 3600],
            ['day' => $day, 'courseid' => $course->id, 'userid' => $s2->id, 'events' => 5, 'timespent' => 1800],
            ['day' => $day, 'courseid' => 0, 'userid' => $s2->id, 'events' => 1, 'timespent' => 0],
        ]);
        $rows = $this->rows('daily_activity', SITEID, 'day');
        $this->assertSame(2, $rows[$day]['active_users']);
        $this->assertSame(16, $rows[$day]['actions']);
        $this->assertEqualsWithDelta(1.5, $rows[$day]['hours'], 0.01);
        $this->assertSame(15, $this->rows('daily_activity', (int)$course->id, 'day')[$day]['actions']);
        $this->assertSame([], $this->rows('daily_activity', SITEID, 'day', ['STARTTIME' => $day + DAYSECS]));

        $rows = $this->rows('course_activity', SITEID, 'course');
        $this->assertSame(['C1'], array_keys($rows));
        $this->assertSame(2, $rows['C1']['active_users']);

        $rows = $this->rows('time_spent', (int)$course->id, 'learner');
        $this->assertEqualsWithDelta(1.0, $rows[fullname($s1)]['hours'], 0.01);
        $this->assertSame($day, $rows[fullname($s1)]['last_active']);
    }
}
