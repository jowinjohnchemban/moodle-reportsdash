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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * New dashboard from a template or from an exported file.
 *
 * Custom data: 'courseid', 'templates' (key => ['name', 'description']).
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $templates = $this->_customdata['templates'] ?? [];

        $mform->addElement('hidden', 'courseid', (int)($this->_customdata['courseid'] ?? 0));
        $mform->setType('courseid', PARAM_INT);

        $from = [];
        $from[] = $mform->createElement('radio', 'from', '', get_string('fromtemplate', 'local_reportsdash'), 'template');
        $from[] = $mform->createElement('radio', 'from', '', get_string('fromfile', 'local_reportsdash'), 'file');
        $mform->addGroup($from, 'fromgroup', get_string('startfrom', 'local_reportsdash'), ' ', false);
        $mform->setDefault('from', $templates ? 'template' : 'file');

        $options = [];
        $list = '';
        foreach ($templates as $key => $t) {
            $options[$key] = $t['name'];
            $list .= \html_writer::tag('dt', s($t['name'])) . \html_writer::tag('dd', s($t['description']));
        }
        $mform->addElement('select', 'template', get_string('template', 'local_reportsdash'), $options);
        $mform->hideIf('template', 'from', 'neq', 'template');
        $mform->addElement('static', 'templatelist', '', \html_writer::tag('dl', $list, ['class' => 'small text-muted mb-0']));
        $mform->hideIf('templatelist', 'from', 'neq', 'template');

        $mform->addElement(
            'filepicker',
            'importfile',
            get_string('importfile', 'local_reportsdash'),
            null,
            ['accepted_types' => ['.json'], 'maxbytes' => 2 * 1024 * 1024]
        );
        $mform->addHelpButton('importfile', 'importfile', 'local_reportsdash');
        $mform->hideIf('importfile', 'from', 'neq', 'file');

        $mform->addElement('text', 'name', get_string('name'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addHelpButton('name', 'importname', 'local_reportsdash');

        $this->add_action_buttons(true, get_string('create'));
    }

    /**
     * A template or a file must be given.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (($data['from'] ?? '') === 'template') {
            if (!isset($this->_customdata['templates'][$data['template'] ?? ''])) {
                $errors['template'] = get_string('required');
            }
        } else {
            $draft = file_get_drafarea_files($data['importfile'] ?? 0);
            if (empty($draft->list)) {
                $errors['importfile'] = get_string('required');
            }
        }
        return $errors;
    }
}
