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

/**
 * External functions.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_reportsdash_get_widget_data' => [
        'classname' => 'local_reportsdash\external\get_widget_data',
        'description' => 'Run a widget\'s source with the given filters and return chart-ready data.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_reportsdash_preview_widget' => [
        'classname' => 'local_reportsdash\external\preview_widget',
        'description' => 'Run unsaved widget settings for the live preview in the widget editor.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_reportsdash_save_layout' => [
        'classname' => 'local_reportsdash\external\save_layout',
        'description' => 'Save the positions and sizes of the widgets on a dashboard.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
