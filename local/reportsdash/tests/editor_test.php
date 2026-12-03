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

use local_reportsdash\external\preview_widget;
use local_reportsdash\external\save_layout;
use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\local\widget_editor;
use local_reportsdash\persistent\audience;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Canvas editor services: saving widgets and layouts, the live preview, filters from the filter bar,
 * and cohort audiences.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\widget_editor
 * @covers     \local_reportsdash\external\save_layout
 * @covers     \local_reportsdash\external\preview_widget
 */
final class editor_test extends \advanced_testcase {
    /**
     * An SQL source listing courses, and an empty dashboard owned by the admin.
     *
     * @return array [source, dashboard]
     */
    protected function make_fixture(): array {
        $this->setAdminUser();
        $src = new source(0, (object)['name' => 'Courses', 'type' => source::TYPE_SQL, 'cachettl' => 0]);
        $src->set_json('config', ['sql' => 'SELECT c.shortname, c.timecreated, 1 AS n FROM {course} c
            WHERE c.id <> %%SITEID%% %%FILTER_COURSES:c.id%% %%FILTER_STARTTIME:c.timecreated%%']);
        $src->create();
        $dash = new dashboard(0, (object)['name' => 'Overview']);
        $dash->create();
        return [$src, $dash];
    }

    /**
     * Form data in the shape moodleform returns it.
     *
     * @param int $sourceid
     * @param array $extra
     * @return \stdClass
     */
    protected function form(int $sourceid, array $extra = []): \stdClass {
        return (object)($extra + [
            'title' => 'Courses', 'type' => 'chart', 'sourceid' => $sourceid, 'charttype' => 'bar', 'showlegend' => 1,
            'dimension' => 'shortname', 'bucket' => 'none', 'series' => "n:sum:Courses", 'splitby' => '',
            'sort' => 'label_asc', 'limit' => 0, 'other' => 0, 'kpicolumn' => '', 'kpiagg' => 'none',
            'kpiformat' => 'number', 'kpidecimals' => 0, 'kpisuffix' => '', 'kpicompare' => 0,
            'text_editor' => ['text' => '', 'format' => FORMAT_HTML], 'w' => 6, 'h' => 4,
        ]);
    }

    /**
     * Saving a widget stores its config and places new widgets below the others.
     */
    public function test_save_places_new_widgets_below(): void {
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();

        $first = widget_editor::save($dash, null, $this->form($src->get('id'), ['w' => 8, 'h' => 5]));
        $second = widget_editor::save(new dashboard($dash->get('id')), null, $this->form($src->get('id')));
        $dash = new dashboard($dash->get('id'));

        $this->assertSame(['x' => 0, 'y' => 0, 'w' => 8, 'h' => 5], $dash->get_widget_position((int)$first->get('id')));
        $this->assertSame(['x' => 0, 'y' => 5, 'w' => 6, 'h' => 4], $dash->get_widget_position((int)$second->get('id')));
        $config = $first->get_json('config');
        $this->assertSame([['column' => 'n', 'agg' => 'sum', 'label' => 'Courses']], $config['transform']['series']);
        $this->assertSame('bar', $config['charttype']);

        // Editing keeps the position and the form shows the saved values.
        widget_editor::save($dash, $first, $this->form($src->get('id'), ['title' => 'Renamed', 'w' => 8, 'h' => 5]));
        $this->assertSame('Renamed', (new widget($first->get('id')))->get('title'));
        $data = widget_editor::form_data(new dashboard($dash->get('id')), new widget($first->get('id')));
        $this->assertSame("n:sum:Courses", $data['series']);
        $this->assertSame(8, $data['w']);
    }

    /**
     * A source the editor may not use is refused, also for the preview.
     */
    public function test_unshared_source_refused(): void {
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();
        $src->set('shared', false);
        $src->update();
        $teacher = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/reportsdash:manageowndashboards', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $teacher->id, \context_system::instance()->id);
        $this->setUser($teacher);
        $mine = new dashboard(0, (object)['name' => 'Mine', 'ownerid' => $teacher->id]);
        $mine->create();
        $this->assertTrue(access::can_edit_dashboard($mine));

        $this->expectException(\moodle_exception::class);
        widget_editor::build($mine, null, $this->form($src->get('id')));
    }

    /**
     * Layout saving clamps positions, ignores foreign widgets and keeps widgets not sent.
     */
    public function test_save_layout(): void {
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();
        $a = widget_editor::save($dash, null, $this->form($src->get('id')));
        $b = widget_editor::save(new dashboard($dash->get('id')), null, $this->form($src->get('id')));
        $other = new dashboard(0, (object)['name' => 'Other']);
        $other->create();
        $foreign = widget_editor::save($other, null, $this->form($src->get('id')));

        $result = save_layout::execute($dash->get('id'), json_encode([
            ['id' => $a->get('id'), 'x' => 10, 'y' => 2, 'w' => 6, 'h' => 30],
            ['id' => $foreign->get('id'), 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 2],
        ]));
        $this->assertSame(2, $result['saved']);
        $dash = new dashboard($dash->get('id'));
        // Width 6 from x 10 does not fit: x is pulled back to 6. Height is capped at 24.
        $this->assertSame(['x' => 6, 'y' => 2, 'w' => 6, 'h' => 24], $dash->get_widget_position((int)$a->get('id')));
        $this->assertNotNull($dash->get_widget_position((int)$b->get('id')));
        $this->assertNull($dash->get_widget_position((int)$foreign->get('id')));
    }

    /**
     * Only editors can save a layout.
     */
    public function test_save_layout_requires_edit(): void {
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();
        (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ALL]))->create();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        save_layout::execute($dash->get('id'), '[]');
    }

    /**
     * The preview runs unsaved settings, returns columns, and reports bad settings as a message.
     */
    public function test_preview(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_course(['shortname' => 'B']);
        $this->getDataGenerator()->create_course(['shortname' => 'A']);
        [$src, $dash] = $this->make_fixture();
        $count = widget::count_records();

        $result = preview_widget::execute($dash->get('id'), 0, 0, '{}', json_encode($this->form($src->get('id'))));
        $this->assertSame('', $result['error']);
        $data = json_decode($result['data'], true);
        $this->assertSame(['A', 'B'], $data['labels']);
        $this->assertSame(['shortname', 'timecreated', 'n'], array_column(json_decode($result['columns'], true), 'name'));
        $this->assertSame($count, widget::count_records(), 'Preview saves nothing');

        $result = preview_widget::execute($dash->get('id'), 0, 0, '{}', json_encode($this->form(999999)));
        $this->assertNotSame('', $result['error']);
        $this->assertSame('', $result['data']);
    }

    /**
     * Filter bar values (dates as Y-m-d, filtercourse) work like starttime, endtime and courses.
     */
    public function test_filter_bar_values(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London');
        global $DB;
        $old = $this->getDataGenerator()->create_course(['shortname' => 'Old']);
        $new = $this->getDataGenerator()->create_course(['shortname' => 'New']);
        $DB->set_field('course', 'timecreated', mktime(12, 0, 0, 1, 15, 2020), ['id' => $old->id]);
        $DB->set_field('course', 'timecreated', mktime(12, 0, 0, 6, 15, 2024), ['id' => $new->id]);
        [$src, $dash] = $this->make_fixture();
        $w = widget_editor::save($dash, null, $this->form($src->get('id')));

        $this->assertSame(0, runner::parse_date('2024-02-30'));
        $this->assertSame(0, runner::parse_date('yesterday'));
        $normal = runner::normalise_filters(['startdate' => '2024-01-01', 'enddate' => '2024-12-31', 'filtercourse' => '5']);
        $this->assertSame(['starttime', 'endtime', 'courses'], array_keys($normal));
        $this->assertSame(86399, $normal['endtime'] - runner::parse_date('2024-12-31'));

        $data = runner::widget_data($w, SITEID, ['startdate' => '2024-01-01']);
        $this->assertSame(['New'], $data['labels']);
        $data = runner::widget_data($w, SITEID, ['filtercourse' => $old->id]);
        $this->assertSame(['Old'], $data['labels']);
    }

    /**
     * Cohort audiences.
     */
    public function test_cohort_audience(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        [, $dash] = $this->make_fixture();
        $cohort = $this->getDataGenerator()->create_cohort();
        $member = $this->getDataGenerator()->create_user();
        $outsider = $this->getDataGenerator()->create_user();
        cohort_add_member($cohort->id, $member->id);
        $aud = new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_COHORT]);
        $aud->set_json('config', ['cohortids' => [(int)$cohort->id]]);
        $aud->create();

        $context = \context_system::instance();
        $this->setUser($member);
        $this->assertTrue(access::can_view_dashboard($dash, $context));
        $this->setUser($outsider);
        $this->assertFalse(access::can_view_dashboard($dash, $context));
    }

    /**
     * The info tip shows the widget's note, else its source's description; the menu offers CSV and Excel.
     */
    public function test_widget_info_and_menu(): void {
        global $PAGE;
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();
        $src->set('description', '<p>Every course but the front page.</p>');
        $src->update();

        $plain = widget_editor::save($dash, null, $this->form($src->get('id')));
        $noted = widget_editor::save(
            new dashboard($dash->get('id')),
            null,
            $this->form($src->get('id'), ['title' => 'Noted', 'note' => 'Counted once a day.'])
        );
        $this->assertSame(
            'Counted once a day.',
            widget_editor::form_data(new dashboard($dash->get('id')), $noted)['note']
        );

        $output = new \local_reportsdash\output\dashboard(
            new dashboard($dash->get('id')),
            SITEID,
            [],
            new \moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')])
        );
        $widgets = [];
        foreach ($output->export_for_template($PAGE->get_renderer('core'))['widgets'] as $w) {
            $widgets[(int)$w['id']] = $w;
        }
        $this->assertSame('Every course but the front page.', $widgets[(int)$plain->get('id')]['info']);
        $this->assertSame('Counted once a day.', $widgets[(int)$noted->get('id')]['info']);
        $this->assertTrue($widgets[(int)$plain->get('id')]['hasmenu']);
        $this->assertStringContainsString('format=excel', $widgets[(int)$plain->get('id')]['excelurl']);
    }

    /**
     * A KPI tile's icon: chosen, none, or guessed from the title and number format.
     */
    public function test_kpi_icon(): void {
        $this->resetAfterTest();
        [$src, $dash] = $this->make_fixture();
        $kpi = function (string $title, string $icon, string $format = 'number') use ($src, $dash) {
            return widget_editor::save(new dashboard($dash->get('id')), null, $this->form(
                $src->get('id'),
                ['type' => 'kpi', 'title' => $title, 'kpicolumn' => 'n', 'kpiagg' => 'sum', 'kpiformat' => $format,
                'kpiicon' => $icon]
            ));
        };
        $this->assertSame('i/grades', $kpi('Learners', 'grades')->get_kpi_icon());
        $this->assertNull($kpi('Learners', 'none')->get_kpi_icon());
        $this->assertSame('i/users', $kpi('Active learners', 'auto')->get_kpi_icon());
        $this->assertSame('i/enrolusers', $kpi('New enrolments', 'auto')->get_kpi_icon());
        $this->assertSame('i/duration', $kpi('Busy', 'auto', 'duration')->get_kpi_icon());
        $this->assertSame('i/report', $kpi('Busy', 'bogus')->get_kpi_icon());
        $this->assertSame('auto', widget_editor::form_data(new dashboard($dash->get('id')), $kpi('X', 'bogus'))['kpiicon']);
    }
}
