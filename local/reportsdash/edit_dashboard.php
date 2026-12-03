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
 * Create, edit or delete a dashboard.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\dashboard_form;
use local_reportsdash\local\access;
use local_reportsdash\local\runner;
use local_reportsdash\persistent\audience;
use local_reportsdash\persistent\dashboard;

$id = optional_param('id', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$dash = $id ? new dashboard($id) : null;
if ($dash) {
    $context = $dash->get_context();
    $courseid = $dash->get_courseid();
} else if ($courseid && $courseid != SITEID) {
    $context = context_course::instance($courseid);
} else {
    $courseid = 0;
    $context = context_system::instance();
}

if ($courseid) {
    require_login(get_course($courseid));
} else {
    require_login();
}
$url = new moodle_url('/local/reportsdash/edit_dashboard.php', $id ? ['id' => $id] : ($courseid ? ['courseid' => $courseid] : []));
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'admin');
$indexurl = new moodle_url('/local/reportsdash/index.php', $courseid ? ['courseid' => $courseid] : []);

if ($dash) {
    if (!access::can_edit_dashboard($dash)) {
        require_capability('local/reportsdash:managedashboards', $context);
    }
} else if (!access::can_create_dashboard($context)) {
    require_capability('local/reportsdash:managedashboards', $context);
}

$title = $dash ? get_string('editdashboard', 'local_reportsdash') : get_string('newdashboard', 'local_reportsdash');
$PAGE->set_title($title);
$PAGE->set_heading(get_string('pluginname', 'local_reportsdash'));

if ($dash && $action === 'delete') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $dash->delete();
        redirect($indexurl, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletedashboard', 'local_reportsdash', format_string($dash->get('name'))),
        new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        $indexurl
    );
    echo $OUTPUT->footer();
    die();
}

$form = new dashboard_form($url, ['courseid' => $courseid]);
if ($dash) {
    $audiencetype = 'none';
    $roles = [];
    $cohorts = [];
    foreach (audience::get_records(['dashid' => $dash->get('id')]) as $aud) {
        $audiencetype = $aud->get('type');
        $roles = $aud->get_json('config')['roleids'] ?? [];
        $cohorts = $aud->get_json('config')['cohortids'] ?? [];
    }
    $form->set_data([
        'id' => $dash->get('id'),
        'courseid' => $courseid,
        'name' => $dash->get('name'),
        'description_editor' => ['text' => (string)$dash->get('description'), 'format' => $dash->get('descriptionformat')],
        'visible' => $dash->get('visible'),
        'theme' => $dash->get_theme(),
        'incourses' => $dash->is_in_courses() ? 1 : 0,
        'period' => $dash->get_default_period(),
        'filters' => $dash->get_json('filters'),
        'audiencetype' => $audiencetype,
        'audienceroles' => $roles,
        'audiencecohorts' => $cohorts,
    ]);
} else {
    $form->set_data(['courseid' => $courseid, 'filters' => ['daterange' => 1, 'course' => $courseid ? 0 : 1]]);
}

if ($form->is_cancelled()) {
    redirect($dash ? new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]) : $indexurl);
} else if ($data = $form->get_data()) {
    $transaction = $DB->start_delegated_transaction();
    $dash = $dash ?: new dashboard(0, (object)['ownerid' => $USER->id, 'contextid' => $context->id]);
    $dash->set('name', $data->name);
    $dash->set('description', $data->description_editor['text']);
    $dash->set('descriptionformat', $data->description_editor['format']);
    $dash->set('visible', !empty($data->visible));
    $filters = [];
    foreach (dashboard::FILTERS as $f) {
        $filters[$f] = !empty($data->filters[$f]) ? 1 : 0;
    }
    $dash->set_json('filters', $filters);
    $settings = $dash->get_json('settings');
    $settings['theme'] = in_array($data->theme ?? '', dashboard::THEMES, true) ? $data->theme : 'light';
    $settings['incourses'] = !$courseid && !empty($data->incourses) ? 1 : 0;
    $period = $data->period ?? '';
    $settings['period'] = in_array($period, runner::PERIODS, true) && $period !== 'custom' ? $period : runner::DEFAULT_PERIOD;
    $dash->set_json('settings', $settings);
    $dash->save();

    // One audience row per dashboard.
    $DB->delete_records(audience::TABLE, ['dashid' => $dash->get('id')]);
    if ($data->audiencetype === audience::TYPE_ALL) {
        (new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ALL]))->create();
    } else if ($data->audiencetype === audience::TYPE_ROLE && !empty($data->audienceroles)) {
        $aud = new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_ROLE]);
        $aud->set_json('config', ['roleids' => array_map('intval', array_values($data->audienceroles))]);
        $aud->create();
    } else if ($data->audiencetype === audience::TYPE_COHORT && !empty($data->audiencecohorts)) {
        $aud = new audience(0, (object)['dashid' => $dash->get('id'), 'type' => audience::TYPE_COHORT]);
        $aud->set_json('config', ['cohortids' => array_map('intval', array_values($data->audiencecohorts))]);
        $aud->create();
    }
    $transaction->allow_commit();

    redirect(
        new moodle_url('/local/reportsdash/view.php', ['id' => $dash->get('id')]),
        get_string('changessaved'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
