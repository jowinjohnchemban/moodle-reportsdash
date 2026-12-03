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
 * Scheduled emails of a dashboard: list, add, edit, delete and send now.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\schedule_form;
use local_reportsdash\local\access;
use local_reportsdash\local\scheduler;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\schedule;

$dashid = required_param('dashid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$dash = new dashboard($dashid);
$courseid = $dash->get_courseid();
if ($courseid) {
    require_login(get_course($courseid));
} else {
    require_login();
}
$context = $dash->get_context();
$url = new moodle_url('/local/reportsdash/schedules.php', ['dashid' => $dashid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'admin');
if (!access::can_edit_dashboard($dash)) {
    require_capability('local/reportsdash:managedashboards', $context);
}
$name = format_string($dash->get('name'), true, ['context' => $context]);
$PAGE->set_title(get_string('schedules', 'local_reportsdash') . ': ' . $name);
$PAGE->set_heading(get_string('pluginname', 'local_reportsdash'));
$PAGE->navbar->add($name, new moodle_url('/local/reportsdash/view.php', ['id' => $dashid]));
$PAGE->navbar->add(get_string('schedules', 'local_reportsdash'), $url);

$record = null;
if ($id) {
    $record = new schedule($id);
    if ((int)$record->get('dashid') !== $dashid) {
        throw new moodle_exception('invalidrecord', 'error');
    }
}

if ($record && $action === 'delete') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $record->delete();
        redirect($url, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeleteschedule', 'local_reportsdash'),
        new moodle_url($url, ['id' => $id, 'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die();
}

if ($record && $action === 'sendnow' && confirm_sesskey()) {
    $count = scheduler::send($record, time());
    redirect(
        $url,
        get_string('emailssent', 'local_reportsdash', $count),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($record || $action === 'add') {
    $formurl = new moodle_url($url, $record ? ['id' => $id] : ['action' => 'add']);
    $form = new schedule_form($formurl, ['courseid' => $courseid]);
    if ($record) {
        $form->set_data([
            'id' => $id,
            'dashid' => $dashid,
            'recipients' => $record->get_recipient_ids(),
            'frequency' => $record->get('frequency'),
            'weekday' => $record->get('weekday'),
            'monthday' => $record->get('monthday'),
            'hour' => $record->get('hour'),
            'daterange' => $record->get('daterange'),
            'enabled' => $record->get('enabled'),
        ]);
    } else {
        $form->set_data(['dashid' => $dashid, 'recipients' => [$USER->id]]);
    }
    if ($form->is_cancelled()) {
        redirect($url);
    } else if ($data = $form->get_data()) {
        $record = $record ?: new schedule(0, (object)['dashid' => $dashid, 'userid' => $USER->id]);
        $record->set_recipient_ids((array)$data->recipients);
        // A field hidden for the chosen frequency may not be sent: keep what was there, or the default.
        $defaults = ['frequency' => 'weekly', 'weekday' => 1, 'monthday' => 1, 'hour' => 7, 'daterange' => 'period'];
        foreach ($defaults as $field => $default) {
            $record->set($field, $data->$field ?? ($record->get('id') ? $record->get($field) : $default));
        }
        $record->set('enabled', !empty($data->enabled));
        $record->set('nextrun', $record->compute_next_run(time()));
        $record->save();
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($record ? 'editschedule' : 'newschedule', 'local_reportsdash'));
    echo html_writer::div(get_string('schedulesintro', 'local_reportsdash'), 'mb-3');
    $form->display();
    echo $OUTPUT->footer();
    die();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('schedules', 'local_reportsdash') . ': ' . $name);
echo html_writer::div(get_string('schedulesintro', 'local_reportsdash'), 'mb-3');
echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'add']), get_string('newschedule', 'local_reportsdash'), 'get');

$schedules = schedule::get_records(['dashid' => $dashid], 'id');
if ($schedules) {
    $table = new html_table();
    $table->head = [get_string('recipients', 'local_reportsdash'), get_string('frequency', 'local_reportsdash'),
        get_string('nextrun', 'local_reportsdash'), get_string('lastrun', 'local_reportsdash'), get_string('actions')];
    foreach ($schedules as $s) {
        $names = [];
        foreach ($s->get_recipient_ids() as $uid) {
            if ($u = $DB->get_record('user', ['id' => $uid, 'deleted' => 0])) {
                $names[] = fullname($u);
            }
        }
        $sid = $s->get('id');
        $actions = [
            $OUTPUT->action_icon(new moodle_url($url, ['id' => $sid]), new pix_icon('t/edit', get_string('edit'))),
            $OUTPUT->action_icon(
                new moodle_url($url, ['id' => $sid, 'action' => 'sendnow', 'sesskey' => sesskey()]),
                new pix_icon('t/email', get_string('sendnow', 'local_reportsdash'))
            ),
            $OUTPUT->action_icon(
                new moodle_url($url, ['id' => $sid, 'action' => 'delete']),
                new pix_icon('t/delete', get_string('delete'))
            ),
        ];
        $table->data[] = [
            s(implode(', ', $names)),
            get_string('frequency_' . $s->get('frequency'), 'local_reportsdash'),
            $s->get('enabled') ? userdate($s->get('nextrun')) : get_string('disabled', 'local_reportsdash'),
            $s->get('lastrun') ? userdate($s->get('lastrun')) : '-',
            implode(' ', $actions),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('noschedules', 'local_reportsdash'), 'info');
}
echo $OUTPUT->footer();
