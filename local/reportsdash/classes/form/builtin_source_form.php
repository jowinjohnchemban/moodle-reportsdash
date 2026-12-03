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

namespace local_reportsdash\form;

use local_reportsdash\local\builtin\registry;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit a source made from a pre-built report.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builtin_source_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'type', 'builtin');
        $mform->setType('type', PARAM_ALPHA);

        $options = registry::options();
        $mform->addElement(
            'selectgroups',
            'report',
            get_string('builtinreport', 'local_reportsdash'),
            ['' => ['' => get_string('choosedots')]] + $options
        );
        $mform->addHelpButton('report', 'builtinreport', 'local_reportsdash');
        $mform->addRule('report', null, 'required', null, 'client');

        $list = '';
        foreach (registry::all() as $report) {
            if ($report->is_available()) {
                $list .= \html_writer::tag('dt', s($report->get_name())) . \html_writer::tag('dd', s($report->get_description()));
            }
        }
        $mform->addElement('static', 'reportlist', '', \html_writer::tag('dl', $list, ['class' => 'small text-muted mb-0']));

        $mform->addElement('text', 'name', get_string('name'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addHelpButton('name', 'builtinname', 'local_reportsdash');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('textarea', 'description', get_string('description'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement('advcheckbox', 'shared', get_string('shared', 'local_reportsdash'));
        $mform->addHelpButton('shared', 'shared', 'local_reportsdash');
        $mform->setDefault('shared', 1);

        $mform->addElement(
            'duration',
            'cachettl',
            get_string('cachettl', 'local_reportsdash'),
            ['optional' => false, 'defaultunit' => MINSECS]
        );
        $mform->addHelpButton('cachettl', 'cachettl', 'local_reportsdash');
        $mform->setDefault('cachettl', registry::DEFAULT_TTL);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Fill in the report's name and description when left empty.
     *
     * @return \stdClass|null
     */
    public function get_data() {
        $data = parent::get_data();
        if ($data && ($report = registry::get((string)$data->report))) {
            if (trim((string)$data->name) === '') {
                $data->name = $report->get_name();
            }
            if (trim((string)$data->description) === '') {
                $data->description = $report->get_description();
            }
        }
        return $data;
    }

    /**
     * The report must exist and be available.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $report = registry::get((string)($data['report'] ?? ''));
        if (!$report || !$report->is_available()) {
            $errors['report'] = get_string('builtinunavailable', 'local_reportsdash');
        }
        if ($data['cachettl'] < 0) {
            $errors['cachettl'] = get_string('error');
        }
        return $errors;
    }
}
