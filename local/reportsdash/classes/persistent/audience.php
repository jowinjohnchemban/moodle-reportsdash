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

namespace local_reportsdash\persistent;

/**
 * Who may view a dashboard.
 *
 * A dashboard with no audience rows is visible only to its owner and to people who can
 * manage dashboards or view all.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audience extends \core\persistent {
    use json_fields;

    /** Table name. */
    const TABLE = 'local_reportsdash_audience';

    /** Anyone with local/reportsdash:view in the context where the dashboard is shown. */
    const TYPE_ALL = 'all';

    /** Users holding one of config.roleids in the context where the dashboard is shown. */
    const TYPE_ROLE = 'role';

    /** Members of one of config.cohortids. */
    const TYPE_COHORT = 'cohort';

    /** All types. */
    const TYPES = [self::TYPE_ALL, self::TYPE_ROLE, self::TYPE_COHORT];

    /**
     * Properties.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'dashid' => ['type' => PARAM_INT],
            'type' => ['type' => PARAM_ALPHA, 'choices' => self::TYPES],
            'config' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
        ];
    }

    /**
     * Validate config JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_config($value) {
        return self::check_json($value);
    }
}
