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

use local_reportsdash\local\sql\validator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit an SQL source.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('textarea', 'description', get_string('description'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement('static', 'sqlwarning', '', \html_writer::div(
            get_string('sqlwarning', 'local_reportsdash'),
            'alert alert-warning'
        ));
        // Help to write the query with an AI assistant: the plugin's rules travel with the request.
        global $OUTPUT;
        $mform->addElement('static', 'aihelper', '', $OUTPUT->render_from_template('local_reportsdash/ai_helper', [
            'uniqid' => \html_writer::random_id('rdai'),
            'guide' => \local_reportsdash\local\sql\ai_guide::text(),
            'guideurl' => (new \moodle_url('/local/reportsdash/aiguide.php'))->out(false),
        ]));
        $mform->addElement(
            'textarea',
            'sql',
            get_string('sql', 'local_reportsdash'),
            ['rows' => 16, 'cols' => 80, 'class' => 'text-monospace', 'spellcheck' => 'false']
        );
        $mform->setType('sql', PARAM_RAW);
        $mform->addRule('sql', null, 'required', null, 'client');
        $mform->addHelpButton('sql', 'sql', 'local_reportsdash');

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
     * Validate the SQL.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $sqlerrors = validator::validate((string)$data['sql']);
        if ($sqlerrors) {
            $messages = [];
            foreach ($sqlerrors as $e) {
                $messages[] = get_string($e['key'], 'local_reportsdash', $e['a']);
            }
            $errors['sql'] = implode('<br>', $messages);
        }
        if ($data['cachettl'] < 0) {
            $errors['cachettl'] = get_string('error');
        }
        return $errors;
    }
}
