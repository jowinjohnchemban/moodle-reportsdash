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

use local_reportsdash\local\source\reportbuilder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit a source that wraps a Report builder custom report.
 *
 * Custom data: 'current' (id of the report already chosen, kept even if the user can no longer view it).
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reportbuilder_source_form extends \moodleform {
    /**
     * Reports offered.
     *
     * @return array id => name
     */
    protected function report_options(): array {
        $options = reportbuilder::report_options();
        $current = (int)($this->_customdata['current'] ?? 0);
        if ($current && !isset($options[$current])) {
            $options[$current] = get_string('reportcurrent', 'local_reportsdash', $current);
        }
        return $options;
    }

    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'type', 'reportbuilder');
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('textarea', 'description', get_string('description'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('description', PARAM_TEXT);

        $options = $this->report_options();
        if (!$options) {
            $mform->addElement(
                'static',
                'noreports',
                '',
                \html_writer::div(get_string('noreports', 'local_reportsdash'), 'alert alert-warning')
            );
        }
        $mform->addElement(
            'select',
            'reportid',
            get_string('report', 'local_reportsdash'),
            [0 => get_string('choosedots')] + $options
        );
        $mform->addHelpButton('reportid', 'report', 'local_reportsdash');
        $mform->addRule('reportid', null, 'required', null, 'client');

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
        $mform->setDefault('cachettl', 300);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * The report must be one the user can view (or the one already chosen).
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['reportid']) || !isset($this->report_options()[(int)$data['reportid']])) {
            $errors['reportid'] = get_string('reportmissing', 'local_reportsdash');
        }
        if ($data['cachettl'] < 0) {
            $errors['cachettl'] = get_string('error');
        }
        return $errors;
    }
}
