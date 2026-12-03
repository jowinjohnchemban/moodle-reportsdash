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
 * Block settings: which dashboard, and optionally one widget.
 *
 * @package    block_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_reportsdash\local\access;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\widget;

/**
 * Edit form.
 */
class block_reportsdash_edit_form extends block_edit_form {
    /**
     * Fields.
     *
     * @param MoodleQuickForm $mform
     */
    protected function specific_definition($mform) {
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement('text', 'config_title', get_string('blocktitle', 'block_reportsdash'));
        $mform->setType('config_title', PARAM_TEXT);

        // Site dashboards, plus dashboards of the course this block is in.
        $contextids = [context_system::instance()->id];
        $coursecontext = $this->page->context->get_course_context(false);
        if ($coursecontext) {
            $contextids[] = $coursecontext->id;
        }
        $viewcontext = $coursecontext ?: context_system::instance();
        $dashboards = [0 => get_string('choosedots')];
        $widgets = [0 => get_string('wholedashboard', 'block_reportsdash')];
        foreach ($contextids as $contextid) {
            foreach (dashboard::get_records(['contextid' => $contextid], 'name') as $dash) {
                if (!access::can_view_dashboard($dash, $viewcontext)) {
                    continue;
                }
                $name = format_string($dash->get('name'));
                $dashboards[$dash->get('id')] = $name;
                foreach (widget::get_records(['dashid' => $dash->get('id')], 'id') as $w) {
                    $widgets[$w->get('id')] = $name . ': ' . format_string($w->get('title') ?: '#' . $w->get('id'));
                }
            }
        }
        $mform->addElement('select', 'config_dashid', get_string('dashboard', 'block_reportsdash'), $dashboards);
        $mform->addElement('select', 'config_widgetid', get_string('widget', 'block_reportsdash'), $widgets);
        $mform->addHelpButton('config_widgetid', 'widget', 'block_reportsdash');
    }

    /**
     * The chosen widget must belong to the chosen dashboard.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['config_widgetid'])) {
            $w = widget::get_record(['id' => $data['config_widgetid']]);
            if (!$w || (int)$w->get('dashid') !== (int)$data['config_dashid']) {
                $errors['config_widgetid'] = get_string('widgetnotindashboard', 'block_reportsdash');
            }
        }
        return $errors;
    }
}
