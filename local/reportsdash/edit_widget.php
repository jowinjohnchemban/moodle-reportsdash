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
 * Add, edit or delete a widget.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\widget_form;
use local_reportsdash\local\widget_editor;

$id = optional_param('id', 0, PARAM_INT);
$dashid = optional_param('dashid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$dash, $widget] = widget_editor::load($id, $dashid);
$context = $dash->get_context();
$courseid = $dash->get_courseid();
if ($courseid) {
    require_login(get_course($courseid));
} else {
    require_login();
}
widget_editor::require_edit($dash);

$url = new moodle_url('/local/reportsdash/edit_widget.php', $id ? ['id' => $id] : ['dashid' => $dash->get('id')]);
$viewurl = new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'admin');
$title = $widget ? get_string('editwidget', 'local_reportsdash') : get_string('addwidget', 'local_reportsdash');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($dash->get('name'), true, ['context' => $context]));

if ($widget && $action === 'delete') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $widget->delete();
        redirect($viewurl, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletewidget', 'local_reportsdash', format_string($widget->get('title'))),
        new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        $viewurl
    );
    echo $OUTPUT->footer();
    die();
}

$form = new widget_form($url->out(false));
$form->set_data_for_dynamic_submission();

if ($form->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $form->get_data()) {
    widget_editor::save($dash, $widget, $data);
    redirect($viewurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
