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
use local_reportsdash\local\sql\ai_guide;
use local_reportsdash\local\sql\validator;
use local_reportsdash\persistent\source;

/**
 * The guide for AI assistants: filled in for this site, and its examples follow its own rules.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\sql\ai_guide
 */
final class ai_guide_test extends \advanced_testcase {
    /**
     * The site's version, database and row cap are filled in; the requirement ends the prompt.
     */
    public function test_text_and_prompt(): void {
        $this->resetAfterTest();
        set_config('maxrows', 1234, 'local_reportsdash');
        $text = ai_guide::text();
        $this->assertStringNotContainsString('{{', $text);
        $this->assertStringContainsString('1234 rows', $text);
        $prompt = ai_guide::prompt('Learners per course');
        $this->assertStringStartsWith($text, $prompt);
        $this->assertStringEndsWith("Learners per course\n", $prompt);
    }

    /**
     * Every example passes the validator and runs, with and without the filters it uses.
     */
    public function test_examples_run(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->getDataGenerator()->enrol_user(
            $this->getDataGenerator()->create_user(['department' => 'Sales'])->id,
            $course->id,
            'student'
        );

        $examples = ai_guide::examples();
        $this->assertGreaterThanOrEqual(5, count($examples));
        foreach ($examples as $i => $sql) {
            $this->assertSame([], validator::validate($sql), "Example $i is refused: $sql");
            $src = new source(0, (object)['name' => "Example $i", 'type' => source::TYPE_SQL, 'cachettl' => 0]);
            $src->set_json('config', ['sql' => $sql]);
            $src->create();
            $filters = ['STARTTIME' => time() - WEEKSECS, 'ENDTIME' => time(), 'COURSES' => $course->id,
                'DEPARTMENT' => 'Sal'];
            foreach ([[], $filters] as $f) {
                $f = array_intersect_key($f, array_flip(\local_reportsdash\local\sql\placeholders::used_filters($sql)));
                $ds = runner::get_dataset($src, runner::context_vars(SITEID, $f), $f);
                $this->assertInstanceOf(\local_reportsdash\local\dataset::class, $ds, "Example $i did not run");
            }
        }
    }
}
