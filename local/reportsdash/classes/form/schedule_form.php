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

use local_reportsdash\persistent\schedule;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit a scheduled email of a dashboard.
 *
 * Custom data: 'courseid' (0 for a site dashboard: recipients are searched among all users;
 * otherwise they are picked from the course's participants).
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $courseid = (int)($this->_customdata['courseid'] ?? 0);

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'dashid');
        $mform->setType('dashid', PARAM_INT);

        if ($courseid) {
            $options = [];
            $context = \context_course::instance($courseid);
            foreach (get_enrolled_users($context, '', 0, 'u.*', null, 0, 0, true) as $user) {
                $options[$user->id] = fullname($user);
            }
            \core_collator::asort($options);
            $mform->addElement(
                'autocomplete',
                'recipients',
                get_string('recipients', 'local_reportsdash'),
                $options,
                ['multiple' => true]
            );
        } else {
            $mform->addElement('autocomplete', 'recipients', get_string('recipients', 'local_reportsdash'), [], [
                'multiple' => true,
                'ajax' => 'core_user/form_user_selector',
                'valuehtmlcallback' => function ($userid) {
                    global $DB;
                    $user = $DB->get_record('user', ['id' => (int)$userid, 'deleted' => 0]);
                    return $user ? s(fullname($user)) : false;
                },
            ]);
        }
        $mform->addHelpButton('recipients', 'recipients', 'local_reportsdash');
        $mform->addRule('recipients', null, 'required', null, 'client');

        $frequencies = [];
        foreach (schedule::FREQUENCIES as $f) {
            $frequencies[$f] = get_string('frequency_' . $f, 'local_reportsdash');
        }
        $mform->addElement('select', 'frequency', get_string('frequency', 'local_reportsdash'), $frequencies);
        $mform->setDefault('frequency', 'weekly');

        $days = [];
        foreach ([1, 2, 3, 4, 5, 6, 0] as $d) {
            $days[$d] = get_string(
                ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][$d],
                'calendar'
            );
        }
        $mform->addElement('select', 'weekday', get_string('weekday', 'local_reportsdash'), $days);
        $mform->setDefault('weekday', 1);
        $mform->hideIf('weekday', 'frequency', 'neq', 'weekly');

        $mform->addElement('select', 'monthday', get_string('monthday', 'local_reportsdash'), array_combine(
            range(1, 28),
            range(1, 28)
        ));
        $mform->setDefault('monthday', 1);
        $mform->hideIf('monthday', 'frequency', 'neq', 'monthly');

        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[$h] = sprintf('%02d:00', $h);
        }
        $mform->addElement('select', 'hour', get_string('sendat', 'local_reportsdash'), $hours);
        $mform->addHelpButton('hour', 'sendat', 'local_reportsdash');
        $mform->setDefault('hour', 7);

        $mform->addElement('select', 'daterange', get_string('emaildaterange', 'local_reportsdash'), [
            'period' => get_string('emaildaterange_period', 'local_reportsdash'),
            'all' => get_string('emaildaterange_all', 'local_reportsdash'),
        ]);
        $mform->addHelpButton('daterange', 'emaildaterange', 'local_reportsdash');

        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', 'local_reportsdash'));
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
