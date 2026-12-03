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
 * Download a dashboard, its widgets and its sources as a JSON file, to import on this or another site.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\local\access;
use local_reportsdash\local\transfer;
use local_reportsdash\persistent\dashboard;

$id = required_param('id', PARAM_INT);
$dash = new dashboard($id);
$courseid = $dash->get_courseid();
if ($courseid) {
    require_login(get_course($courseid));
} else {
    require_login();
}
$PAGE->set_url(new moodle_url('/local/reportsdash/export_dashboard.php', ['id' => $id]));
$PAGE->set_context($dash->get_context());
if (!access::can_edit_dashboard($dash)) {
    require_capability('local/reportsdash:managedashboards', $dash->get_context());
}
require_sesskey();

$json = json_encode(transfer::export($dash), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$filename = clean_filename(core_text::strtolower(trim($dash->get('name'))) ?: 'dashboard') . '.json';
\core\session\manager::write_close();
send_file($json, $filename, 0, 0, true, true, 'application/json');
