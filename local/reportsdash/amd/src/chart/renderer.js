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
 * Turns a widget payload ({charttype, labels, series}) into a Chart.js chart.
 *
 * Chart presets: bar, hbar, stackedbar, line, area, pie, doughnut, radar, polarArea, scatter, bubble,
 * barline (first series as bars, the rest as lines, on one shared axis).
 *
 * @module     local_reportsdash/chart/renderer
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Chart from 'local_reportsdash/vendor/chart-lazy';
import {themeFor, slot} from 'local_reportsdash/chart/palette';

const CIRCULAR = ['pie', 'doughnut', 'polarArea'];
const MAX_SLICES = 8;

const lang = () => document.documentElement.lang || undefined;

/**
 * Number formatter.
 *
 * @param {boolean} compact Short form for axis ticks (1.2K).
 * @returns {function(number): string}
 */
export const numberFormatter = (compact = false) => {
    const fmt = new Intl.NumberFormat(lang(), compact ? {notation: 'compact', maximumFractionDigits: 1}
        : {maximumFractionDigits: 2});
    return (v) => (v === null || v === undefined || Number.isNaN(+v) ? '' : fmt.format(+v));
};

const reducedMotion = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Fold slices past the palette into one grey "Other" slice, so colours are never reused.
 *
 * @param {string[]} labels
 * @param {number[]} data
 * @param {string} otherLabel
 * @returns {{labels: string[], data: number[]}}
 */
const foldSlices = (labels, data, otherLabel) => {
    if (labels.length <= MAX_SLICES) {
        return {labels, data};
    }
    const keep = MAX_SLICES - 1;
    const rest = data.slice(keep).reduce((a, b) => a + (+b || 0), 0);
    return {labels: labels.slice(0, keep).concat([otherLabel]), data: data.slice(0, keep).concat([rest])};
};

/**
 * Build the Chart.js config.
 *
 * @param {object} payload Widget payload from local_reportsdash_get_widget_data.
 * @param {object} theme From palette.themeFor().
 * @param {object} strings {other}
 * @returns {object}
 */
export const buildConfig = (payload, theme, strings) => {
    const preset = payload.charttype || 'bar';
    const series = payload.series || [];
    let labels = payload.labels || [];
    const fmt = numberFormatter();
    const fmtCompact = numberFormatter(true);
    let type = preset;
    let datasets;

    if (CIRCULAR.includes(preset)) {
        const first = series[0] || {label: '', data: []};
        const folded = foldSlices(labels, first.data, strings.other);
        labels = folded.labels;
        datasets = [{
            label: first.label,
            data: folded.data,
            // The remainder slice ("Other", from here or from the server transform) is grey.
            backgroundColor: folded.labels.map((l, i) =>
                (i === folded.labels.length - 1 && l === strings.other) ? theme.overflow : slot(theme, i)),
            borderColor: theme.surface,
            borderWidth: 2,
        }];
    } else if (preset === 'scatter' || preset === 'bubble') {
        // X comes from the dimension; Y from series 1; bubble size from series 2.
        const ys = series[0] ? series[0].data : [];
        const rs = series[1] ? series[1].data : [];
        const rmax = Math.max(1, ...rs.map((v) => +v || 0));
        datasets = [{
            label: series[0] ? series[0].label : '',
            data: labels.map((x, i) => (preset === 'bubble'
                ? {x: +x, y: ys[i], r: 4 + 16 * Math.sqrt((+rs[i] || 0) / rmax)}
                : {x: +x, y: ys[i]})),
            backgroundColor: slot(theme, 0) + (preset === 'bubble' ? '99' : ''),
            borderColor: theme.surface,
            borderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6,
        }];
        labels = undefined;
    } else {
        const isLine = preset === 'line' || preset === 'area' || preset === 'radar';
        const many = labels.length > 20;
        type = preset === 'area' ? 'line' : (['hbar', 'stackedbar', 'barline'].includes(preset) ? 'bar' : preset);
        datasets = series.map((s, i) => {
            const colour = slot(theme, i);
            const asLine = isLine || (preset === 'barline' && i > 0);
            const ds = {label: s.label, data: s.data, borderColor: colour, backgroundColor: colour};
            if (asLine) {
                Object.assign(ds, {
                    type: preset === 'barline' ? 'line' : undefined,
                    borderWidth: 2,
                    pointRadius: many ? 0 : 4,
                    pointHoverRadius: 5,
                    pointBackgroundColor: colour,
                    pointBorderColor: theme.surface,
                    pointBorderWidth: 2,
                    tension: 0.25,
                    spanGaps: true,
                    fill: preset === 'area' ? (series.length > 1 ? 'stack' : 'origin') : false,
                    backgroundColor: preset === 'area' || preset === 'radar' ? colour + '33' : colour,
                });
            } else {
                Object.assign(ds, {
                    borderWidth: preset === 'stackedbar' ? {top: 2} : 0,
                    borderColor: preset === 'stackedbar' ? theme.surface : colour,
                    borderRadius: preset === 'stackedbar' ? 0 : 4,
                    borderSkipped: 'start',
                    maxBarThickness: 48,
                });
            }
            return ds;
        });
    }

    const circular = CIRCULAR.includes(preset);
    const showLegend = payload.showlegend !== false && (circular || datasets.length > 1);
    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion() ? false : {duration: 400},
        color: theme.text,
        font: {family: getComputedStyle(document.body).fontFamily},
        interaction: circular || preset === 'scatter' || preset === 'bubble'
            ? {mode: 'nearest', intersect: true} : {mode: 'index', intersect: false},
        plugins: {
            legend: {display: showLegend, position: circular ? 'right' : 'top', labels: {color: theme.text, boxWidth: 12}},
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const raw = ctx.raw && typeof ctx.raw === 'object' ? ctx.raw.y : ctx.raw;
                        return `${ctx.dataset.label || ctx.label || ''}: ${fmt(raw)}`;
                    },
                },
            },
        },
    };

    if (preset === 'radar') {
        options.scales = {r: {grid: {color: theme.grid}, angleLines: {color: theme.grid},
            pointLabels: {color: theme.muted}, ticks: {color: theme.muted, backdropColor: 'transparent', callback: fmtCompact}}};
    } else if (preset === 'polarArea') {
        options.scales = {r: {grid: {color: theme.grid}, ticks: {color: theme.muted, backdropColor: 'transparent',
            callback: fmtCompact}}};
    } else if (!circular) {
        const stacked = preset === 'stackedbar' || (preset === 'area' && datasets.length > 1);
        const value = {beginAtZero: preset !== 'scatter' && preset !== 'bubble', stacked,
            grid: {color: theme.grid}, border: {display: false}, ticks: {color: theme.muted, callback: fmtCompact}};
        const category = {stacked, grid: {display: false}, border: {color: theme.grid},
            ticks: {color: theme.muted, autoSkip: true, maxRotation: 0}};
        if (preset === 'scatter' || preset === 'bubble') {
            options.scales = {x: Object.assign({}, value, {type: 'linear', beginAtZero: false}), y: value};
        } else if (preset === 'hbar') {
            options.indexAxis = 'y';
            options.scales = {x: value, y: category};
        } else {
            options.scales = {x: category, y: value};
        }
    }

    const data = {datasets};
    if (labels !== undefined) {
        data.labels = labels;
    }
    return {type, data, options};
};

/**
 * Draw a chart in a canvas.
 *
 * @param {HTMLCanvasElement} canvas
 * @param {object} payload
 * @param {object} strings {other}
 * @param {function(string, string)|null} onPick Called with (column, value) when a bar or slice is clicked,
 *     for charts whose payload names a drill column.
 * @returns {Chart}
 */
export const renderChart = (canvas, payload, strings, onPick = null) => {
    const theme = themeFor(canvas.parentElement);
    const config = buildConfig(payload, theme, strings);
    if (onPick && payload.drill) {
        config.options.onClick = (event, elements, chart) => {
            if (!elements.length) {
                return;
            }
            const index = elements[0].index;
            const label = chart.data.labels[index];
            // A folded "Other" slice stands for several values.
            if (label === strings.other || payload.labels[index] === undefined) {
                return;
            }
            onPick(payload.drill, String(payload.labels[index]));
        };
        config.options.onHover = (event, elements) => {
            const target = event.native && event.native.target;
            if (target) {
                target.style.cursor = elements.length ? 'pointer' : '';
            }
        };
    }
    return new Chart(canvas, config);
};

/**
 * Draw a sparkline (no axes, no legend) for KPI tiles.
 *
 * @param {HTMLCanvasElement} canvas
 * @param {object} spark {labels, series}
 * @returns {Chart}
 */
export const renderSparkline = (canvas, spark) => {
    const theme = themeFor(canvas.parentElement);
    const colour = slot(theme, 0);
    const fmt = numberFormatter();
    return new Chart(canvas, {
        type: 'line',
        data: {
            labels: spark.labels,
            datasets: [{data: spark.series[0] ? spark.series[0].data : [], borderColor: colour, backgroundColor: colour + '22',
                borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, fill: 'origin', tension: 0.25, spanGaps: true}],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: {mode: 'index', intersect: false},
            plugins: {legend: {display: false}, tooltip: {callbacks: {label: (ctx) => fmt(ctx.raw)}}},
            scales: {x: {display: false}, y: {display: false, beginAtZero: true}},
        },
    });
};
