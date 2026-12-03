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
use local_reportsdash\local\runner;

/**
 * Searching and sorting the rows on the View details page.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_reportsdash\local\runner
 */
final class details_test extends \advanced_testcase {
    /**
     * Rows of courses with a number and an empty cell.
     *
     * @return dataset
     */
    protected function rows(): dataset {
        return dataset::from_rows([
            ['course' => 'Biology 10', 'learners' => 9],
            ['course' => 'biology 2', 'learners' => 120],
            ['course' => 'History', 'learners' => null],
            ['course' => 'Art', 'learners' => 15],
        ], false, ['course' => dataset::TYPE_TEXT, 'learners' => dataset::TYPE_INT]);
    }

    /**
     * Search ignores case and looks in every column.
     */
    public function test_search_rows(): void {
        $this->assertCount(2, runner::search_rows($this->rows(), 'BIOLOGY')->rows);
        $this->assertSame('biology 2', runner::search_rows($this->rows(), '120')->rows[0]['course']);
        $this->assertCount(4, runner::search_rows($this->rows(), '  ')->rows);
        $this->assertCount(0, runner::search_rows($this->rows(), 'chemistry')->rows);
    }

    /**
     * Numbers sort by value, text in natural order, empty cells last either way; unknown columns are ignored.
     */
    public function test_sort_rows(): void {
        $sorted = runner::sort_rows($this->rows(), 'learners');
        $this->assertSame([9, 15, 120, null], array_column($sorted->rows, 'learners'));
        $sorted = runner::sort_rows($this->rows(), 'learners', true);
        $this->assertSame([120, 15, 9, null], array_column($sorted->rows, 'learners'));
        $sorted = runner::sort_rows($this->rows(), 'course');
        $this->assertSame(['Art', 'biology 2', 'Biology 10', 'History'], array_column($sorted->rows, 'course'));
        $this->assertSame('Biology 10', runner::sort_rows($this->rows(), 'nope')->rows[0]['course']);
    }
}
