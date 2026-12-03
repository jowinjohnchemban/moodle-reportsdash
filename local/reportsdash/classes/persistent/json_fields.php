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
 * Helpers for persistents that keep JSON in text columns.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait json_fields {
    /**
     * Decode a JSON column.
     *
     * @param string $field
     * @return array
     */
    public function get_json(string $field): array {
        $raw = $this->raw_get($field);
        if ($raw === null || $raw === '') {
            return [];
        }
        $value = json_decode($raw, true);
        return is_array($value) ? $value : [];
    }

    /**
     * Encode and set a JSON column.
     *
     * @param string $field
     * @param array $value
     * @return static
     */
    public function set_json(string $field, array $value) {
        return $this->raw_set($field, json_encode($value));
    }

    /**
     * Validation helper: the column must hold a JSON object or list, or be empty.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected static function check_json($value) {
        if ($value === null || $value === '') {
            return true;
        }
        if (!is_array(json_decode($value, true))) {
            return new \lang_string('invalidjson', 'local_reportsdash');
        }
        return true;
    }
}
