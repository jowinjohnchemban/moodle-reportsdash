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

/**
 * Turns a dataset into chart series: group by a dimension, bucket dates, aggregate, pivot, sort, limit.
 *
 * Config keys (all optional):
 *  - dimension: column for the x axis / pie slices. Empty means one point per row, labelled by row number.
 *  - bucket:    none|day|week|month|year, for timestamp dimensions.
 *  - series:    list of ['column' => name, 'agg' => none|count|sum|avg|min|max, 'label' => text].
 *               Empty means every numeric column except the dimension, with agg "none" (or "sum" when bucketing).
 *  - splitby:   column whose distinct values become separate series of series[0] (pivot).
 *  - sort:      none|label_asc|label_desc|value_asc|value_desc (value = first series).
 *  - limit:     keep the first N labels after sorting; 0 = all.
 *  - other:     with limit, add the remainder as an "Other" label (only for count/sum series).
 *  - fillgaps:  with bucket, add empty buckets between the first and last (default true).
 *
 * @package    local_reportsdash
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transform {
    /** @var string[] */
    const AGGS = ['none', 'count', 'sum', 'avg', 'min', 'max'];

    /** @var string[] */
    const BUCKETS = ['none', 'day', 'week', 'month', 'year'];

    /** @var int Safety cap on generated buckets. */
    const MAX_BUCKETS = 2000;

    /** @var array */
    protected $config;

    /** @var \DateTimeZone */
    protected $tz;

    /** @var string Label used for the remainder bucket. */
    protected $otherlabel;

    /**
     * Constructor.
     *
     * @param array $config See class doc.
     * @param \DateTimeZone|null $tz Timezone for date buckets (the viewer's).
     * @param string $otherlabel
     */
    public function __construct(array $config, ?\DateTimeZone $tz = null, string $otherlabel = 'Other') {
        $this->config = self::normalise($config);
        $this->tz = $tz ?: new \DateTimeZone('UTC');
        $this->otherlabel = $otherlabel;
    }

    /**
     * Fill defaults and drop unknown values.
     *
     * @param array $config
     * @return array
     */
    public static function normalise(array $config): array {
        $c = [
            'dimension' => isset($config['dimension']) ? (string)$config['dimension'] : '',
            'bucket' => isset($config['bucket']) && in_array($config['bucket'], self::BUCKETS, true) ? $config['bucket'] : 'none',
            'series' => [],
            'splitby' => isset($config['splitby']) ? (string)$config['splitby'] : '',
            'sort' => isset($config['sort']) ? (string)$config['sort'] : 'none',
            'limit' => isset($config['limit']) ? max(0, (int)$config['limit']) : 0,
            'other' => !empty($config['other']),
            'fillgaps' => !isset($config['fillgaps']) || !empty($config['fillgaps']),
        ];
        if (!empty($config['series']) && is_array($config['series'])) {
            foreach ($config['series'] as $s) {
                $s = (array)$s;
                if (!isset($s['column'])) {
                    continue;
                }
                $c['series'][] = [
                    'column' => (string)$s['column'],
                    'agg' => isset($s['agg']) && in_array($s['agg'], self::AGGS, true) ? $s['agg'] : 'none',
                    'label' => isset($s['label']) ? (string)$s['label'] : '',
                ];
            }
        }
        return $c;
    }

    /**
     * Run the transform.
     *
     * @param dataset $ds
     * @return array ['labels' => string[], 'series' => [['label','column','agg','data' => float[]]], 'dimensiontype' => string]
     */
    public function apply(dataset $ds): array {
        $c = $this->config;
        $dimension = $c['dimension'];
        $dimtype = $dimension !== '' ? $ds->type_of($dimension) : null;
        if ($dimension !== '' && $dimtype === null && $ds->rows) {
            throw new \coding_exception('Unknown dimension column: ' . $dimension);
        }
        $bucket = $dimtype === dataset::TYPE_TIMESTAMP ? $c['bucket'] : 'none';

        $series = $c['series'];
        if (!$series) {
            foreach ($ds->columns as $col) {
                if (
                    $col['name'] !== $dimension && $col['name'] !== $c['splitby']
                        && in_array($col['type'], [dataset::TYPE_INT, dataset::TYPE_FLOAT], true)
                ) {
                    $series[] = ['column' => $col['name'], 'agg' => $bucket !== 'none' ? 'sum' : 'none', 'label' => ''];
                }
            }
        }
        $aggregate = $bucket !== 'none' || $c['splitby'] !== '';
        foreach ($series as $s) {
            if ($s['agg'] !== 'none') {
                $aggregate = true;
            }
        }
        if ($aggregate) {
            foreach ($series as $i => $s) {
                if ($s['agg'] === 'none') {
                    $series[$i]['agg'] = 'sum';
                }
            }
        }

        if ($c['splitby'] !== '' && $series) {
            $result = $this->pivot($ds, $dimension, $dimtype, $bucket, $series[0], $c['splitby']);
        } else if ($aggregate) {
            $result = $this->group($ds, $dimension, $dimtype, $bucket, $series);
        } else {
            $result = $this->passthrough($ds, $dimension, $dimtype, $series);
        }

        if ($bucket !== 'none' && $c['fillgaps']) {
            $result = $this->fill_gaps($result, $bucket);
        }
        $result = $this->sort_and_limit($result, $series);
        $result['dimensiontype'] = $bucket !== 'none' ? 'bucket:' . $bucket : ($dimtype ?: 'index');
        return $result;
    }

    /**
     * Aggregate one column over all rows (KPI tiles).
     *
     * @param dataset $ds
     * @param string $column
     * @param string $agg
     * @return float|null
     */
    public static function aggregate_all(dataset $ds, string $column, string $agg) {
        $values = [];
        foreach ($ds->rows as $row) {
            $values[] = array_key_exists($column, $row) ? $row[$column] : null;
        }
        if ($agg === 'none') {
            // First row's value.
            return $values && is_numeric($values[0]) ? (float)$values[0] : null;
        }
        return self::aggregate($values, $agg);
    }

    /**
     * Aggregate a list of values. Nulls are skipped; count of a missing column counts rows.
     *
     * @param array $values
     * @param string $agg
     * @return float|null
     */
    public static function aggregate(array $values, string $agg) {
        if ($agg === 'count') {
            $n = 0;
            foreach ($values as $v) {
                if ($v !== null) {
                    $n++;
                }
            }
            return (float)$n;
        }
        $nums = [];
        foreach ($values as $v) {
            if ($v !== null && is_numeric($v)) {
                $nums[] = (float)$v;
            }
        }
        if (!$nums) {
            return $agg === 'sum' ? 0.0 : null;
        }
        switch ($agg) {
            case 'sum':
                return array_sum($nums);
            case 'avg':
                return array_sum($nums) / count($nums);
            case 'min':
                return min($nums);
            case 'max':
                return max($nums);
        }
        return $nums[0];
    }

    /**
     * Label and sort key for a dimension value.
     *
     * @param mixed $value
     * @param string|null $dimtype
     * @param string $bucket
     * @return string
     */
    protected function label($value, ?string $dimtype, string $bucket): string {
        if ($value === null || $value === '') {
            return '';
        }
        if ($dimtype !== dataset::TYPE_TIMESTAMP) {
            return (string)$value;
        }
        $dt = (new \DateTime('@' . (int)$value))->setTimezone($this->tz);
        switch ($bucket) {
            case 'year':
                return $dt->format('Y');
            case 'month':
                return $dt->format('Y-m');
            case 'week':
                // Label a week by its Monday.
                $dt->modify('monday this week');
                return $dt->format('Y-m-d');
            default:
                return $dt->format('Y-m-d');
        }
    }

    /**
     * One point per row.
     *
     * @param dataset $ds
     * @param string $dimension
     * @param string|null $dimtype
     * @param array $series
     * @return array
     */
    protected function passthrough(dataset $ds, string $dimension, ?string $dimtype, array $series): array {
        $labels = [];
        $out = $this->empty_series($series);
        foreach ($ds->rows as $i => $row) {
            $labels[] = $dimension !== '' ? $this->label($row[$dimension], $dimtype, 'none') : (string)($i + 1);
            foreach ($series as $j => $s) {
                $v = isset($row[$s['column']]) ? $row[$s['column']] : null;
                $out[$j]['data'][] = is_numeric($v) ? (float)$v : null;
            }
        }
        return ['labels' => $labels, 'series' => $out];
    }

    /**
     * Group rows by dimension label and aggregate each series.
     *
     * @param dataset $ds
     * @param string $dimension
     * @param string|null $dimtype
     * @param string $bucket
     * @param array $series
     * @return array
     */
    protected function group(dataset $ds, string $dimension, ?string $dimtype, string $bucket, array $series): array {
        $groups = [];
        foreach ($ds->rows as $row) {
            $key = $dimension !== '' ? $this->label($row[$dimension], $dimtype, $bucket) : '';
            foreach ($series as $j => $s) {
                $missing = $s['agg'] === 'count' ? 1 : null;
                $groups[$key][$j][] = array_key_exists($s['column'], $row) ? $row[$s['column']] : $missing;
            }
        }
        if ($dimtype === dataset::TYPE_TIMESTAMP) {
            ksort($groups, SORT_STRING);
        }
        $out = $this->empty_series($series);
        $labels = [];
        foreach ($groups as $key => $cols) {
            $labels[] = (string)$key;
            foreach ($series as $j => $s) {
                $out[$j]['data'][] = self::aggregate($cols[$j], $s['agg']);
            }
        }
        return ['labels' => $labels, 'series' => $out];
    }

    /**
     * One series per distinct value of $splitby.
     *
     * @param dataset $ds
     * @param string $dimension
     * @param string|null $dimtype
     * @param string $bucket
     * @param array $s The series to pivot.
     * @param string $splitby
     * @return array
     */
    protected function pivot(dataset $ds, string $dimension, ?string $dimtype, string $bucket, array $s, string $splitby): array {
        $cells = [];
        $labels = [];
        $splits = [];
        foreach ($ds->rows as $row) {
            $key = $dimension !== '' ? $this->label($row[$dimension], $dimtype, $bucket) : '';
            $split = isset($row[$splitby]) ? (string)$row[$splitby] : '';
            $labels[$key] = true;
            $splits[$split] = true;
            $cells[$split][$key][] = array_key_exists($s['column'], $row) ? $row[$s['column']] : ($s['agg'] === 'count' ? 1 : null);
        }
        if ($dimtype === dataset::TYPE_TIMESTAMP) {
            ksort($labels, SORT_STRING);
        }
        $labels = array_map('strval', array_keys($labels));
        $out = [];
        $empty = in_array($s['agg'], ['count', 'sum'], true) ? 0.0 : null;
        foreach (array_keys($splits) as $split) {
            $data = [];
            foreach ($labels as $key) {
                $data[] = isset($cells[$split][$key]) ? self::aggregate($cells[$split][$key], $s['agg']) : $empty;
            }
            $out[] = ['label' => (string)$split, 'column' => $s['column'], 'agg' => $s['agg'], 'data' => $data];
        }
        return ['labels' => $labels, 'series' => $out];
    }

    /**
     * Insert empty buckets so time series have no holes.
     *
     * @param array $result
     * @param string $bucket
     * @return array
     */
    protected function fill_gaps(array $result, string $bucket): array {
        $labels = array_values(array_filter($result['labels'], function ($l) {
            return $l !== '';
        }));
        if (count($labels) < 2) {
            return $result;
        }
        $formats = ['day' => 'Y-m-d', 'week' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'];
        $steps = ['day' => '+1 day', 'week' => '+1 week', 'month' => '+1 month', 'year' => '+1 year'];
        $parse = ['day' => 'Y-m-d', 'week' => 'Y-m-d', 'month' => 'Y-m-d', 'year' => 'Y-m-d'];
        $first = $labels[0];
        $last = end($labels);
        $start = \DateTime::createFromFormat($parse[$bucket], $bucket === 'year' ? $first . '-01-01' :
            ($bucket === 'month' ? $first . '-01' : $first), $this->tz);
        if (!$start) {
            return $result;
        }
        $index = array_flip($result['labels']);
        $newlabels = [];
        $n = 0;
        for ($d = $start; $n < self::MAX_BUCKETS; $d->modify($steps[$bucket]), $n++) {
            $label = $d->format($formats[$bucket]);
            $newlabels[] = $label;
            if ($label >= $last) {
                break;
            }
        }
        $series = [];
        foreach ($result['series'] as $s) {
            $data = [];
            $fill = in_array($s['agg'], ['count', 'sum'], true) ? 0.0 : null;
            foreach ($newlabels as $label) {
                $data[] = isset($index[$label]) ? $s['data'][$index[$label]] : $fill;
            }
            $s['data'] = $data;
            $series[] = $s;
        }
        return ['labels' => $newlabels, 'series' => $series];
    }

    /**
     * Apply sort, limit and "Other".
     *
     * @param array $result
     * @param array $series Series config, used to decide whether "Other" is meaningful.
     * @return array
     */
    protected function sort_and_limit(array $result, array $series): array {
        $c = $this->config;
        $order = array_keys($result['labels']);
        $first = isset($result['series'][0]) ? $result['series'][0]['data'] : [];
        switch ($c['sort']) {
            case 'label_asc':
            case 'label_desc':
                usort($order, function ($a, $b) use ($result) {
                    return strnatcasecmp($result['labels'][$a], $result['labels'][$b]);
                });
                if ($c['sort'] === 'label_desc') {
                    $order = array_reverse($order);
                }
                break;
            case 'value_asc':
            case 'value_desc':
                usort($order, function ($a, $b) use ($first) {
                    return ($first[$a] ?? 0) <=> ($first[$b] ?? 0);
                });
                if ($c['sort'] === 'value_desc') {
                    $order = array_reverse($order);
                }
                break;
        }

        $rest = [];
        if ($c['limit'] > 0 && count($order) > $c['limit']) {
            $rest = array_slice($order, $c['limit']);
            $order = array_slice($order, 0, $c['limit']);
        }
        $canother = $rest && $c['other'];
        foreach ($result['series'] as $s) {
            if (!in_array($s['agg'], ['count', 'sum', 'none'], true)) {
                $canother = false;
            }
        }

        $labels = [];
        foreach ($order as $i) {
            $labels[] = $result['labels'][$i];
        }
        if ($canother) {
            $labels[] = $this->otherlabel;
        }
        foreach ($result['series'] as $k => $s) {
            $data = [];
            foreach ($order as $i) {
                $data[] = $s['data'][$i];
            }
            if ($canother) {
                $sum = 0.0;
                foreach ($rest as $i) {
                    $sum += (float)$s['data'][$i];
                }
                $data[] = $sum;
            }
            $result['series'][$k]['data'] = $data;
        }
        $result['labels'] = $labels;
        return $result;
    }

    /**
     * Series skeletons.
     *
     * @param array $series
     * @return array
     */
    protected function empty_series(array $series): array {
        $out = [];
        foreach ($series as $s) {
            $out[] = [
                'label' => $s['label'] !== '' ? $s['label'] : $s['column'],
                'column' => $s['column'],
                'agg' => $s['agg'],
                'data' => [],
            ];
        }
        return $out;
    }
}
