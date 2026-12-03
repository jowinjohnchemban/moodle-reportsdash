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

namespace local_reportsdash\task;

use local_reportsdash\local\builtin\registry;
use local_reportsdash\local\stats;

/**
 * Summarise yesterday's (and any missed day's) activity from the standard log.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class build_stats extends \core\task\scheduled_task {
    /** Days done per run, so a long backlog is spread over several nights. */
    const MAX_DAYS = 62;

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:buildstats', 'local_reportsdash');
    }

    /**
     * Run.
     */
    public function execute() {
        if (!stats::available()) {
            mtrace('The standard log is not installed; nothing to summarise.');
            return;
        }
        if ($made = registry::install_sources()) {
            mtrace("Made {$made} pre-built report source(s).");
        }
        $days = stats::build(0, self::MAX_DAYS, new \text_progress_trace());
        mtrace("Summarised {$days} day(s).");
    }
}
