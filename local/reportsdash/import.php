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
 * New dashboard from a template or from a file exported from another dashboard.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\import_form;
use local_reportsdash\local\access;
use local_reportsdash\local\transfer;

$courseid = optional_param('courseid', 0, PARAM_INT);
if ($courseid && $courseid != SITEID) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($courseid);
    $PAGE->set_pagelayout('incourse');
} else {
    $courseid = 0;
    require_login();
    $context = context_system::instance();
    $PAGE->set_pagelayout('admin');
}
$url = new moodle_url('/local/reportsdash/import.php', $courseid ? ['courseid' => $courseid] : []);
$indexurl = new moodle_url('/local/reportsdash/index.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($url);
$PAGE->set_context($context);
if (!access::can_create_dashboard($context)) {
    require_capability('local/reportsdash:managedashboards', $context);
}
$title = get_string('newfromtemplate', 'local_reportsdash');
$PAGE->set_title($title);
$PAGE->set_heading($courseid ? format_string($course->fullname) : get_string('pluginname', 'local_reportsdash'));

$templates = transfer::templates((bool)$courseid);
$form = new import_form($url, ['courseid' => $courseid, 'templates' => $templates]);
$error = '';
if ($form->is_cancelled()) {
    redirect($indexurl);
} else if ($data = $form->get_data()) {
    try {
        if ($data->from === 'template') {
            $import = $templates[$data->template]['data'];
            $name = trim((string)$data->name) !== '' ? $data->name : $templates[$data->template]['name'];
        } else {
            $import = transfer::parse((string)$form->get_file_content('importfile'));
            $name = trim((string)$data->name) !== '' ? $data->name : null;
        }
        $dash = transfer::import($import, $context, $name);
        redirect(
            new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]),
            get_string('imported', 'local_reportsdash'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if ($error) {
    echo $OUTPUT->notification($error, 'error');
}
echo html_writer::div(get_string('importintro', 'local_reportsdash'), 'mb-3');
$form->display();
echo $OUTPUT->footer();
