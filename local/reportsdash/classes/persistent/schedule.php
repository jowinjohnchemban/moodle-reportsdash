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
 * A scheduled email of a dashboard: a digest of its widgets and, for recipients who may export,
 * a zip of CSV files.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule extends \core\persistent {
    use json_fields;

    /** Table name. */
    const TABLE = 'local_reportsdash_schedule';

    /** Frequencies. */
    const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    /** Date ranges: all data, or the period since the previous email (one day, week or month). */
    const RANGES = ['all', 'period'];

    /**
     * Properties.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'dashid' => ['type' => PARAM_INT],
            'userid' => ['type' => PARAM_INT, 'default' => 0],
            'recipients' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'frequency' => ['type' => PARAM_ALPHA, 'default' => 'weekly', 'choices' => self::FREQUENCIES],
            'hour' => ['type' => PARAM_INT, 'default' => 7],
            'weekday' => ['type' => PARAM_INT, 'default' => 1],
            'monthday' => ['type' => PARAM_INT, 'default' => 1],
            'daterange' => ['type' => PARAM_ALPHA, 'default' => 'period', 'choices' => self::RANGES],
            'enabled' => ['type' => PARAM_BOOL, 'default' => true],
            'nextrun' => ['type' => PARAM_INT, 'default' => 0],
            'lastrun' => ['type' => PARAM_INT, 'default' => 0],
        ];
    }

    /**
     * Validate recipients JSON.
     *
     * @param string|null $value
     * @return true|\lang_string
     */
    protected function validate_recipients($value) {
        return self::check_json($value);
    }

    /**
     * Hour of the day 0-23.
     *
     * @param int $value
     * @return true|\lang_string
     */
    protected function validate_hour($value) {
        return $value >= 0 && $value <= 23 ? true : new \lang_string('error');
    }

    /**
     * Recipient user ids.
     *
     * @return int[]
     */
    public function get_recipient_ids(): array {
        $ids = $this->get_json('recipients')['userids'] ?? [];
        return array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    }

    /**
     * Set recipient user ids.
     *
     * @param int[] $ids
     * @return static
     */
    public function set_recipient_ids(array $ids) {
        return $this->set_json('recipients', ['userids' => array_values(array_unique(array_filter(array_map('intval', $ids))))]);
    }

    /**
     * Dashboard.
     *
     * @return dashboard
     */
    public function get_dashboard(): dashboard {
        return new dashboard($this->get('dashid'));
    }

    /**
     * Next time the email is due after $after, in the server timezone.
     *
     * @param int $after
     * @return int
     */
    public function compute_next_run(int $after): int {
        $tz = \core_date::get_server_timezone_object();
        $date = new \DateTime('@' . $after);
        $date->setTimezone($tz);
        $hour = (int)$this->get('hour');
        $candidate = clone $date;
        $candidate->setTime($hour, 0, 0);
        switch ($this->get('frequency')) {
            case 'daily':
                if ($candidate->getTimestamp() <= $after) {
                    $candidate->modify('+1 day')->setTime($hour, 0, 0);
                }
                break;
            case 'weekly':
                // ISO day: 1 Monday ... 7 Sunday; weekday 0 means Sunday.
                $want = (int)$this->get('weekday') ?: 7;
                $diff = ($want - (int)$candidate->format('N') + 7) % 7;
                $candidate->modify("+{$diff} days")->setTime($hour, 0, 0);
                if ($candidate->getTimestamp() <= $after) {
                    $candidate->modify('+7 days')->setTime($hour, 0, 0);
                }
                break;
            default:
                $day = max(1, min(28, (int)$this->get('monthday')));
                $candidate->setDate((int)$candidate->format('Y'), (int)$candidate->format('n'), $day)->setTime($hour, 0, 0);
                if ($candidate->getTimestamp() <= $after) {
                    $candidate->modify('first day of next month')->setDate(
                        (int)$candidate->format('Y'),
                        (int)$candidate->format('n'),
                        $day
                    )->setTime($hour, 0, 0);
                }
        }
        return $candidate->getTimestamp();
    }

    /**
     * Start of the period an email covers when it is sent at $time.
     *
     * @param int $time
     * @return int
     */
    public function period_start(int $time): int {
        $date = new \DateTime('@' . $time);
        $date->setTimezone(\core_date::get_server_timezone_object());
        $date->modify(['daily' => '-1 day', 'weekly' => '-7 days', 'monthly' => '-1 month'][$this->get('frequency')]);
        return $date->getTimestamp();
    }
}
