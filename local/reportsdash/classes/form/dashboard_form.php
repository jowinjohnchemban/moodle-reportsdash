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
 * Create or edit a dashboard's settings and audience.
 *
 * Custom data: 'courseid' (fixed course for a course dashboard, 0 for a site dashboard).
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_form extends \moodleform {
    /**
     * Cohorts the user may choose: those visible in the dashboard's context and above.
     *
     * @return array id => name
     */
    protected function cohort_options(): array {
        global $DB;
        $courseid = (int)($this->_customdata['courseid'] ?? 0);
        $context = $courseid ? \context_course::instance($courseid) : \context_system::instance();
        $contextids = array_merge([$context->id], $context->get_parent_context_ids());
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $options = [];
        foreach ($DB->get_records_select('cohort', "contextid {$insql}", $params, 'name', 'id, name, contextid') as $c) {
            $options[$c->id] = format_string($c->name, true, ['context' => \context::instance_by_id($c->contextid)]);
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
        $mform->addElement('hidden', 'courseid');
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('editor', 'description_editor', get_string('description'), ['rows' => 4], ['maxfiles' => 0]);
        $mform->setType('description_editor', PARAM_RAW);

        $mform->addElement('advcheckbox', 'visible', get_string('visible'));
        $mform->setDefault('visible', 1);

        if (empty($this->_customdata['courseid'])) {
            $mform->addElement(
                'advcheckbox',
                'incourses',
                get_string('incourses', 'local_reportsdash'),
                get_string('incourses_label', 'local_reportsdash')
            );
            $mform->addHelpButton('incourses', 'incourses', 'local_reportsdash');
        }

        $filters = [];
        foreach (['daterange', 'course'] as $f) {
            $filters[] = $mform->createElement('advcheckbox', $f, '', get_string('filter_' . $f, 'local_reportsdash'));
        }
        $mform->addGroup($filters, 'filters', get_string('globalfilters', 'local_reportsdash'), '&nbsp;', true);
        $mform->addHelpButton('filters', 'globalfilters', 'local_reportsdash');

        $periods = [];
        foreach (\local_reportsdash\local\runner::PERIODS as $period) {
            if ($period !== 'custom') {
                $periods[$period] = get_string('period_' . $period, 'local_reportsdash');
            }
        }
        $mform->addElement('select', 'period', get_string('defaultperiod', 'local_reportsdash'), $periods);
        $mform->addHelpButton('period', 'defaultperiod', 'local_reportsdash');
        $mform->setDefault('period', \local_reportsdash\local\runner::DEFAULT_PERIOD);
        $mform->hideIf('period', 'filters[daterange]', 'notchecked');

        $themes = [];
        foreach (\local_reportsdash\persistent\dashboard::THEMES as $theme) {
            $themes[$theme] = get_string('theme_' . $theme, 'local_reportsdash');
        }
        $mform->addElement('select', 'theme', get_string('theme', 'local_reportsdash'), $themes);
        $mform->addHelpButton('theme', 'theme', 'local_reportsdash');

        $mform->addElement('header', 'audienceheader', get_string('audience', 'local_reportsdash'));
        $mform->addElement('select', 'audiencetype', get_string('audience', 'local_reportsdash'), [
            'none' => get_string('audience_none', 'local_reportsdash'),
            'all' => get_string('audience_all', 'local_reportsdash'),
            'role' => get_string('audience_role', 'local_reportsdash'),
            'cohort' => get_string('audience_cohort', 'local_reportsdash'),
        ]);
        $mform->addHelpButton('audiencetype', 'audience', 'local_reportsdash');

        $roles = [];
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            $roles[$role->id] = $role->localname;
        }
        $mform->addElement('autocomplete', 'audienceroles', get_string('roles'), $roles, ['multiple' => true]);
        $mform->hideIf('audienceroles', 'audiencetype', 'neq', 'role');

        $mform->addElement(
            'autocomplete',
            'audiencecohorts',
            get_string('cohorts', 'cohort'),
            $this->cohort_options(),
            ['multiple' => true]
        );
        $mform->hideIf('audiencecohorts', 'audiencetype', 'neq', 'cohort');

        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
