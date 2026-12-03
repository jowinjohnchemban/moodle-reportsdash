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

namespace local_reportsdash\external;

/**
 * Builders for external structures that pick the right classes on Moodle 4.1 and 4.2+.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait structures {
    /**
     * Class name for an external structure type.
     *
     * @param string $name e.g. external_value
     * @return string
     */
    protected static function ext(string $name): string {
        return class_exists('\core_external\\' . $name) ? '\core_external\\' . $name : '\\' . $name;
    }

    /**
     * An external_value.
     *
     * @param string $type
     * @param string $desc
     * @param int $required VALUE_REQUIRED or VALUE_DEFAULT.
     * @param mixed $default
     * @return object
     */
    protected static function value(string $type, string $desc, int $required = VALUE_REQUIRED, $default = null) {
        $class = self::ext('external_value');
        return new $class($type, $desc, $required, $default);
    }

    /**
     * An external_single_structure.
     *
     * @param array $keys
     * @return object
     */
    protected static function single(array $keys) {
        $class = self::ext('external_single_structure');
        return new $class($keys);
    }

    /**
     * An external_function_parameters.
     *
     * @param array $keys
     * @return object
     */
    protected static function params(array $keys) {
        $class = self::ext('external_function_parameters');
        return new $class($keys);
    }
}
