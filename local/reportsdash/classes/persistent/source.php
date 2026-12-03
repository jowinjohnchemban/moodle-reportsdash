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

use local_reportsdash\local\sql\validator;

/**
 * A data source ("report"): custom SQL, a custom report made with Moodle's Report builder, or a
 * pre-built report.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source extends \core\persistent {
    use json_fields;

    /** Table name. */
    const TABLE = 'local_reportsdash_source';

    /** Custom SQL source. */
    const TYPE_SQL = 'sql';

    /** Report builder custom report: config {"reportid": int}. */
    const TYPE_REPORTBUILDER = 'reportbuilder';

    /** Pre-built report: config {"report": key}. */
    const TYPE_BUILTIN = 'builtin';

    /** All types. */
    const TYPES = [self::TYPE_SQL, self::TYPE_REPORTBUILDER, self::TYPE_BUILTIN];

    /**
     * Properties.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'name' => ['type' => PARAM_TEXT],
            'description' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'type' => ['type' => PARAM_ALPHA, 'default' => self::TYPE_SQL, 'choices' => self::TYPES],
            'config' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'contextid' => ['type' => PARAM_INT, 'default' => function () {
                return \context_system::instance()->id;
            }],
            'ownerid' => ['type' => PARAM_INT, 'default' => 0],
            'shared' => ['type' => PARAM_BOOL, 'default' => true],
            'cachettl' => ['type' => PARAM_INT, 'default' => 300],
        ];
    }

    /**
     * Validate config JSON, and the SQL of SQL sources.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_config($value) {
        $check = self::check_json($value);
        if ($check !== true) {
            return $check;
        }
        if ($this->raw_get('type') === self::TYPE_SQL) {
            $config = json_decode((string)$value, true) ?: [];
            $errors = validator::validate(isset($config['sql']) ? (string)$config['sql'] : '');
            if ($errors) {
                return new \lang_string($errors[0]['key'], 'local_reportsdash', $errors[0]['a']);
            }
        }
        if ($this->raw_get('type') === self::TYPE_REPORTBUILDER) {
            $config = json_decode((string)$value, true) ?: [];
            if (empty($config['reportid']) || (int)$config['reportid'] <= 0) {
                return new \lang_string('reportmissing', 'local_reportsdash');
            }
        }
        if ($this->raw_get('type') === self::TYPE_BUILTIN) {
            $config = json_decode((string)$value, true) ?: [];
            $key = isset($config['report']) ? (string)$config['report'] : '';
            if (!\local_reportsdash\local\builtin\registry::get($key)) {
                return new \lang_string('builtinmissing', 'local_reportsdash', $key);
            }
        }
        return true;
    }

    /**
     * SQL text of an SQL source.
     *
     * @return string
     */
    public function get_sql(): string {
        $config = $this->get_json('config');
        return isset($config['sql']) ? (string)$config['sql'] : '';
    }

    /**
     * Report id of a Report builder source.
     *
     * @return int
     */
    public function get_reportid(): int {
        $config = $this->get_json('config');
        return (int)($config['reportid'] ?? 0);
    }

    /**
     * Report key of a pre-built report source.
     *
     * @return string
     */
    public function get_builtin(): string {
        $config = $this->get_json('config');
        return (string)($config['report'] ?? '');
    }
}
