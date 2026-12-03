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

/**
 * Make the activity summary now instead of waiting for the night ("Prepare now", for administrators).
 *
 * Does what the nightly task does, for every missed day, while the administrator watches.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// The progress bar is sent as the work goes on.
define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\builtin\registry;
use local_reportsdash\local\stats;

$returnurl = optional_param('returnurl', '/local/reportsdash/index.php', PARAM_LOCALURL);

require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

$PAGE->set_url(new moodle_url('/local/reportsdash/prepare.php', ['returnurl' => $returnurl]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('preparing', 'local_reportsdash'));
$PAGE->set_heading(get_string('pluginname', 'local_reportsdash'));
$back = new moodle_url($returnurl);

if (!data_submitted() || !confirm_sesskey()) {
    redirect($back);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('preparing', 'local_reportsdash'));

if (!stats::available()) {
    echo $OUTPUT->notification(get_string('summarynolog', 'local_reportsdash'), 'warning', false);
} else {
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    registry::install_sources();
    // One step of the bar per day summarised.
    $total = max(1, stats::days_to_build());
    $bar = new progress_bar('local_reportsdash_prepare', 500, true);
    $trace = new class ($bar, $total) extends progress_trace {
        /** @var progress_bar */
        protected $bar;
        /** @var int */
        protected $total;
        /** @var int */
        protected $done = 0;

        /**
         * Constructor.
         *
         * @param progress_bar $bar
         * @param int $total
         */
        public function __construct(progress_bar $bar, int $total) {
            $this->bar = $bar;
            $this->total = $total;
        }

        /**
         * A day is done.
         *
         * @param string $message The day and its row count.
         * @param int $depth
         */
        public function output($message, $depth = 0) {
            $this->done++;
            $this->bar->update($this->done, $this->total, $message);
        }
    };
    $days = stats::build(0, 0, $trace);
    $bar->update_full(100, get_string('summaryready', 'local_reportsdash', $days));
    // Widgets keep results for a while: drop them so the new figures show at once.
    cache::make('local_reportsdash', 'results')->purge();
}
echo $OUTPUT->continue_button($back);
echo $OUTPUT->footer();
