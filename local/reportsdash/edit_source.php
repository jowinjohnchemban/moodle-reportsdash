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
 * Create, edit or delete a source: custom SQL, a Report builder custom report or a pre-built report.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_reportsdash\form\builtin_source_form;
use local_reportsdash\form\reportbuilder_source_form;
use local_reportsdash\form\source_form;
use local_reportsdash\local\access;
use local_reportsdash\local\source\reportbuilder;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login();
$context = context_system::instance();
$record = $id ? new source($id) : null;
$type = $record ? $record->get('type') : optional_param('type', source::TYPE_SQL, PARAM_ALPHA);
if (!in_array($type, source::TYPES, true)) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$url = new moodle_url('/local/reportsdash/edit_source.php', $id ? ['id' => $id] : ['type' => $type]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$indexurl = new moodle_url('/local/reportsdash/index.php');

if (!access::can_manage_source($record ?: new source(0, (object)['type' => $type]))) {
    require_capability(
        $type === source::TYPE_SQL ? 'local/reportsdash:managesql' : 'local/reportsdash:managesources',
        $context
    );
}
if ($type === source::TYPE_REPORTBUILDER && !reportbuilder::available()) {
    throw new moodle_exception('reportbuilderdisabled', 'local_reportsdash');
}

if ($record) {
    $title = get_string('editsource', 'local_reportsdash');
} else {
    $titles = [source::TYPE_SQL => 'newsource', source::TYPE_REPORTBUILDER => 'newrbsource',
        source::TYPE_BUILTIN => 'newbuiltinsource'];
    $title = get_string($titles[$type], 'local_reportsdash');
}
$PAGE->set_title($title);
$PAGE->set_heading(get_string('pluginname', 'local_reportsdash'));

if ($record && $action === 'delete') {
    $inuse = widget::count_records(['sourceid' => $record->get('id')]);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        if ($inuse) {
            throw new moodle_exception('sourceinuse', 'local_reportsdash', $indexurl, $inuse);
        }
        $record->delete();
        redirect($indexurl, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    if ($inuse) {
        echo $OUTPUT->notification(get_string('sourceinuse', 'local_reportsdash', $inuse), 'error');
        echo $OUTPUT->continue_button($indexurl);
    } else {
        echo $OUTPUT->confirm(
            get_string('confirmdeletesource', 'local_reportsdash', format_string($record->get('name'))),
            new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
            $indexurl
        );
    }
    echo $OUTPUT->footer();
    die();
}

if ($type === source::TYPE_REPORTBUILDER) {
    $form = new reportbuilder_source_form($url, ['current' => $record ? $record->get_reportid() : 0]);
} else if ($type === source::TYPE_BUILTIN) {
    $form = new builtin_source_form($url);
} else {
    $form = new source_form($url);
}
if ($record) {
    $form->set_data([
        'id' => $record->get('id'),
        'name' => $record->get('name'),
        'description' => $record->get('description'),
        'sql' => $record->get_sql(),
        'reportid' => $record->get_reportid(),
        'report' => $record->get_builtin(),
        'shared' => $record->get('shared'),
        'cachettl' => $record->get('cachettl'),
    ]);
}

if ($form->is_cancelled()) {
    redirect($indexurl);
} else if ($data = $form->get_data()) {
    $record = $record ?: new source(0, (object)['ownerid' => $USER->id, 'type' => $type]);
    $record->set('name', $data->name);
    $record->set('description', $data->description);
    $record->set('shared', !empty($data->shared));
    $record->set('cachettl', (int)$data->cachettl);
    if ($type === source::TYPE_REPORTBUILDER) {
        $record->set_json('config', ['reportid' => (int)$data->reportid]);
    } else if ($type === source::TYPE_BUILTIN) {
        $record->set_json('config', ['report' => (string)$data->report]);
    } else {
        $record->set_json('config', ['sql' => (string)$data->sql]);
    }
    $record->save();
    redirect(
        new moodle_url('/local/reportsdash/source.php', ['id' => $record->get('id')]),
        get_string('changessaved'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
