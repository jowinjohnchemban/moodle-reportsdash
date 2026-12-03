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

namespace local_reportsdash\local;

use local_reportsdash\local\source\base as source_impl;
use local_reportsdash\persistent\dashboard;
use local_reportsdash\persistent\schedule;
use local_reportsdash\persistent\source;
use local_reportsdash\persistent\widget;

/**
 * Sends scheduled dashboard emails.
 *
 * Each recipient's email is built while acting as that recipient, so it holds only what they would
 * see on the dashboard: recipients who cannot view the dashboard are skipped, %%USERID%% is theirs,
 * and the CSV files are attached only when they may export.
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scheduler {
    /** Items listed per chart in the email. */
    const TOP_ITEMS = 5;

    /**
     * Send every email that is due.
     *
     * @param int $now
     * @param \progress_trace|null $trace
     * @return int Emails sent.
     */
    public static function run_due(int $now, ?\progress_trace $trace = null): int {
        $sent = 0;
        $due = schedule::get_records_select('enabled = 1 AND nextrun > 0 AND nextrun <= :now', ['now' => $now], 'nextrun');
        foreach ($due as $schedule) {
            // Move the next run first, so a failure does not resend every few minutes.
            $schedule->set('lastrun', $now);
            $schedule->set('nextrun', $schedule->compute_next_run($now));
            $schedule->update();
            if (!dashboard::record_exists($schedule->get('dashid'))) {
                continue;
            }
            $sent += self::send($schedule, $now, $trace);
        }
        return $sent;
    }

    /**
     * Send one schedule to all its recipients.
     *
     * @param schedule $schedule
     * @param int $now
     * @param \progress_trace|null $trace
     * @return int Emails sent.
     */
    public static function send(schedule $schedule, int $now, ?\progress_trace $trace = null): int {
        global $DB, $USER;
        $dash = $schedule->get_dashboard();
        $original = $USER;
        $sent = 0;
        foreach ($schedule->get_recipient_ids() as $userid) {
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
            if (!$user) {
                continue;
            }
            \core\session\manager::set_user($user);
            force_current_language($user->lang);
            try {
                $courseid = runner::resolve_courseid($dash, 0);
                $context = runner::view_context($dash, $courseid);
                if (!access::can_view_dashboard($dash, $context)) {
                    if ($trace) {
                        $trace->output("User {$userid} cannot view dashboard {$dash->get('id')}; skipped.");
                    }
                    continue;
                }
                $email = self::build($schedule, $dash, $courseid, $context, $now);
                $from = \core_user::get_noreply_user();
                $ok = email_to_user(
                    $user,
                    $from,
                    $email['subject'],
                    $email['text'],
                    $email['html'],
                    $email['attachment'] ?? '',
                    $email['attachname'] ?? ''
                );
                if ($ok) {
                    $sent++;
                }
                if (!empty($email['dir'])) {
                    remove_dir($email['dir']);
                }
            } catch (\moodle_exception $e) {
                if ($trace) {
                    $trace->output("Dashboard {$dash->get('id')} for user {$userid}: " . $e->getMessage());
                }
            } finally {
                force_current_language('');
                \core\session\manager::set_user($original);
            }
        }
        return $sent;
    }

    /**
     * Filters for the email: the period since the last email, or none.
     *
     * @param schedule $schedule
     * @param int $now
     * @return array Raw filters as the dashboard uses them.
     */
    public static function filters(schedule $schedule, int $now): array {
        if ($schedule->get('daterange') !== 'period') {
            return [];
        }
        return ['starttime' => $schedule->period_start($now), 'endtime' => $now];
    }

    /**
     * Subject, text, HTML and attachment for the current user.
     *
     * @param schedule $schedule
     * @param dashboard $dash
     * @param int $courseid
     * @param \context $context
     * @param int $now
     * @return array
     */
    public static function build(schedule $schedule, dashboard $dash, int $courseid, \context $context, int $now): array {
        $filters = self::filters($schedule, $now);
        $name = format_string($dash->get('name'), true, ['context' => $context]);
        $params = ['id' => $dash->get('id')];
        if ($filters) {
            $tz = \core_date::get_server_timezone();
            $params['startdate'] = userdate($filters['starttime'], '%Y-%m-%d', $tz, false);
            $params['enddate'] = userdate($filters['endtime'], '%Y-%m-%d', $tz, false);
        }
        $url = new \moodle_url('/local/reportsdash/view.php', $params);
        $period = $filters ? get_string('emailperiod', 'local_reportsdash', [
            'from' => userdate($filters['starttime'], get_string('strftimedate', 'core_langconfig')),
            'to' => userdate($filters['endtime'], get_string('strftimedate', 'core_langconfig')),
        ]) : get_string('emailallperiod', 'local_reportsdash');

        $lines = [];
        $rows = [];
        $files = [];
        $canexport = has_capability('local/reportsdash:export', $context);
        foreach ($dash->get_placed_widgets() as $placed) {
            /** @var widget $widget */
            $widget = $placed['widget'];
            if ($widget->get('type') === 'text') {
                continue;
            }
            $title = format_string($widget->get('title'), true, ['context' => $context]);
            try {
                $summary = self::summary(runner::widget_data($widget, $courseid, $filters));
                if ($canexport) {
                    $files[self::filename($title, count($files))] = self::csv($widget, $courseid, $filters);
                }
            } catch (\moodle_exception $e) {
                $summary = get_string('loadfailed', 'local_reportsdash');
            }
            $lines[] = $title . ': ' . $summary;
            $th = \html_writer::tag('th', s($title), ['style' => 'text-align:left;padding:4px 12px 4px 0']);
            $rows[] = \html_writer::tag('tr', $th . \html_writer::tag('td', s($summary), ['style' => 'padding:4px 0']));
        }

        $a = ['name' => $name, 'period' => $period, 'url' => $url->out(false)];
        $out = [
            'subject' => get_string('emailsubject', 'local_reportsdash', $a),
            'text' => get_string('emailintro', 'local_reportsdash', $a) . "\n\n" . implode("\n", $lines) . "\n\n" .
                get_string('emailopen', 'local_reportsdash') . ': ' . $a['url'],
            'html' => \html_writer::tag('p', s(get_string('emailintro', 'local_reportsdash', $a))) .
                \html_writer::tag('table', implode('', $rows)) .
                \html_writer::tag('p', \html_writer::link($url, get_string('emailopen', 'local_reportsdash'))),
        ];
        if ($files) {
            $dir = make_request_directory();
            $zip = $dir . '/dashboard.zip';
            $packer = get_file_packer('application/zip');
            $content = [];
            foreach ($files as $filename => $csv) {
                $content[$filename] = [$csv];
            }
            if ($packer->archive_to_pathname($content, $zip)) {
                $out['attachment'] = $zip;
                $out['attachname'] = clean_filename($name ?: 'dashboard') . '.zip';
                $out['dir'] = $dir;
            }
        }
        return $out;
    }

    /**
     * One line describing a widget's data.
     *
     * @param array $data From runner::widget_data().
     * @return string
     */
    public static function summary(array $data): string {
        if ($data['type'] === 'kpi') {
            if ($data['value'] === null) {
                return '-';
            }
            $value = format_float((float)$data['value'], (int)$data['decimals']);
            if ($data['format'] === 'percent') {
                $value .= '%';
            } else if ($data['format'] === 'duration') {
                $value = format_time((int)round($data['value']));
            } else if ($data['suffix'] !== '') {
                $value .= ' ' . $data['suffix'];
            }
            if ($data['previous'] !== null && (float)$data['previous'] != 0.0) {
                $change = ((float)$data['value'] - (float)$data['previous']) / abs((float)$data['previous']) * 100;
                $value .= ' (' . ($change >= 0 ? '+' : '') . format_float($change, 1) . '%)';
            }
            return $value;
        }
        if ($data['type'] === 'table') {
            return get_string('emailrows', 'local_reportsdash', $data['total']);
        }
        if (empty($data['labels']) || empty($data['series'])) {
            return get_string('nodata', 'local_reportsdash');
        }
        $values = $data['series'][0]['data'];
        $items = [];
        foreach (array_slice($data['labels'], 0, self::TOP_ITEMS, true) as $i => $label) {
            $v = $values[$i] ?? null;
            $items[] = $label . ' ' . ($v === null ? '-' : format_float((float)$v, floor((float)$v) == (float)$v ? 0 : 1));
        }
        if (count($data['labels']) > self::TOP_ITEMS) {
            $items[] = '…';
        }
        return implode(', ', $items);
    }

    /**
     * The source rows behind a widget as CSV, with dates written out.
     *
     * @param widget $widget
     * @param int $courseid
     * @param array $rawfilters
     * @return string
     */
    public static function csv(widget $widget, int $courseid, array $rawfilters): string {
        $record = new source($widget->get('sourceid'));
        $filters = runner::clean_filters(runner::normalise_filters($rawfilters), source_impl::create($record));
        $ds = runner::get_dataset($record, runner::context_vars($courseid, $filters), $filters);
        $out = fopen('php://temp', 'w+');
        fputcsv($out, $ds->column_names(), ',', '"', '');
        $format = get_string('strftimedatetimeshort', 'core_langconfig');
        foreach ($ds->rows as $row) {
            foreach ($ds->columns as $col) {
                if ($col['type'] === dataset::TYPE_TIMESTAMP && !empty($row[$col['name']])) {
                    $row[$col['name']] = userdate($row[$col['name']], $format);
                }
            }
            fputcsv($out, array_values($row), ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    /**
     * A unique file name for a widget's CSV.
     *
     * @param string $title
     * @param int $index
     * @return string
     */
    protected static function filename(string $title, int $index): string {
        $base = clean_filename(trim($title)) ?: 'widget';
        return sprintf('%02d-%s.csv', $index + 1, \core_text::substr($base, 0, 60));
    }
}
