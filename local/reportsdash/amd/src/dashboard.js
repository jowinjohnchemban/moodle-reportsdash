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
 * Loads each widget's data when it scrolls into view and renders charts, KPI tiles and tables.
 *
 * All text from data is inserted with textContent, never as HTML.
 *
 * @module     local_reportsdash/dashboard
 * @copyright  2026
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {get_strings as getStrings} from 'core/str';
import {renderChart, renderSparkline, numberFormatter} from 'local_reportsdash/chart/renderer';

const STRINGS = ['nodata', 'other', 'truncatedshort', 'datatable', 'loadfailed', 'chartsummary', 'previousperiod'];

let stringsPromise = null;

/**
 * Lang strings, fetched once.
 *
 * @returns {Promise<object>}
 */
const strings = () => {
    if (!stringsPromise) {
        stringsPromise = Promise.resolve(getStrings(STRINGS.map((key) => ({key, component: 'local_reportsdash'}))))
            .then((values) => STRINGS.reduce((acc, key, i) => Object.assign(acc, {[key]: values[i]}), {}));
    }
    return stringsPromise;
};

/**
 * Create an element.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} text
 * @returns {HTMLElement}
 */
const el = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text) {
        node.textContent = text;
    }
    return node;
};

/**
 * Accessible table version of chart data, visually hidden.
 *
 * @param {object} payload
 * @param {object} str
 * @returns {HTMLElement}
 */
const dataTable = (payload, str) => {
    const fmt = numberFormatter();
    const table = el('table', 'sr-only visually-hidden');
    table.appendChild(el('caption', '', str.datatable));
    const head = table.createTHead().insertRow();
    head.appendChild(el('th', '', ''));
    (payload.series || []).forEach((s) => head.appendChild(el('th', '', s.label)));
    const body = table.createTBody();
    (payload.labels || []).forEach((label, i) => {
        const row = body.insertRow();
        row.appendChild(el('th', '', String(label)));
        (payload.series || []).forEach((s) => row.appendChild(el('td', '', fmt(s.data[i]))));
    });
    return table;
};

/**
 * Format a KPI value.
 *
 * @param {number|null} value
 * @param {object} payload
 * @returns {string}
 */
const formatKpi = (value, payload) => {
    if (value === null || value === undefined) {
        return '–';
    }
    const decimals = payload.decimals || 0;
    const opts = {minimumFractionDigits: decimals, maximumFractionDigits: decimals};
    const locale = document.documentElement.lang || undefined;
    if (payload.format === 'percent') {
        return new Intl.NumberFormat(locale, opts).format(value) + '%';
    }
    if (payload.format === 'duration') {
        const s = Math.round(value);
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        return h ? `${h}h ${m}m` : `${m}m ${s % 60}s`;
    }
    return new Intl.NumberFormat(locale, opts).format(value) + (payload.suffix ? ' ' + payload.suffix : '');
};

/**
 * Render a chart widget.
 *
 * @param {HTMLElement} widget
 * @param {HTMLElement} body
 * @param {object} payload
 * @param {object} str
 */
const showChart = (widget, body, payload, str) => {
    const box = el('div', 'rd-chart');
    const canvas = el('canvas');
    canvas.setAttribute('role', 'img');
    const title = widget.querySelector('h3');
    canvas.setAttribute('aria-label', str.chartsummary.replace('{$a}', title ? title.textContent : ''));
    box.appendChild(canvas);
    body.appendChild(box);
    body.appendChild(dataTable(payload, str));
    const chart = renderChart(canvas, payload, {other: str.other});

    const png = widget.querySelector('[data-action="png"]');
    if (png) {
        png.hidden = false;
        png.addEventListener('click', () => {
            const a = document.createElement('a');
            a.href = chart.toBase64Image('image/png', 1);
            a.download = (title ? title.textContent.trim() : 'chart') + '.png';
            a.click();
        });
    }
};

/**
 * Render a KPI tile.
 *
 * @param {HTMLElement} body
 * @param {object} payload
 * @param {object} str
 */
const showKpi = (body, payload, str) => {
    const tile = el('div', 'rd-kpi');
    tile.appendChild(el('div', 'rd-kpi-value', formatKpi(payload.value, payload)));
    if (payload.previous !== null && payload.previous !== undefined && payload.value !== null) {
        const diff = payload.value - payload.previous;
        const pct = payload.previous ? (diff / Math.abs(payload.previous)) * 100 : null;
        const up = diff >= 0;
        const arrow = up ? '▲' : '▼';
        const text = pct === null ? `${arrow} ${formatKpi(Math.abs(diff), payload)}`
            : `${arrow} ${Math.abs(pct).toFixed(1)}%`;
        const delta = el('div', 'rd-kpi-delta small ' + (up ? 'up' : 'down'), text);
        delta.appendChild(el('span', 'text-muted ml-1 ms-1', str.previousperiod));
        tile.appendChild(delta);
    }
    if (payload.sparkline && payload.sparkline.labels && payload.sparkline.labels.length > 1) {
        const spark = el('div', 'rd-kpi-spark mt-2');
        const canvas = el('canvas');
        canvas.setAttribute('aria-hidden', 'true');
        spark.appendChild(canvas);
        tile.appendChild(spark);
        body.appendChild(tile);
        renderSparkline(canvas, payload.sparkline);
        return;
    }
    body.appendChild(tile);
};

/**
 * Render a table widget.
 *
 * @param {HTMLElement} body
 * @param {object} payload
 */
const showTable = (body, payload) => {
    const dateFmt = new Intl.DateTimeFormat(document.documentElement.lang || undefined,
        {dateStyle: 'medium', timeStyle: 'short'});
    const fmt = numberFormatter();
    const table = el('table', 'table table-sm table-striped rd-table mb-0');
    const head = table.createTHead().insertRow();
    payload.columns.forEach((c) => head.appendChild(el('th', '', c.name)));
    const tbody = table.createTBody();
    payload.rows.forEach((row) => {
        const tr = tbody.insertRow();
        row.forEach((v, i) => {
            const type = payload.columns[i].type;
            let text = v === null ? '' : String(v);
            if (type === 'timestamp' && +v > 0) {
                text = dateFmt.format(new Date(+v * 1000));
            } else if ((type === 'int' || type === 'float') && v !== null && v !== '') {
                text = fmt(v);
            }
            const td = el('td', type === 'int' || type === 'float' ? 'text-right text-end' : '', text);
            tr.appendChild(td);
        });
    });
    body.appendChild(table);
};

/**
 * Fetch and render one widget.
 *
 * @param {HTMLElement} widget
 * @param {object} config Dashboard config {courseid, filters}.
 */
const loadWidget = (widget, config) => {
    const body = widget.querySelector('.rd-body');
    const request = {
        methodname: 'local_reportsdash_get_widget_data',
        args: {
            widgetid: parseInt(widget.dataset.widgetid, 10),
            courseid: config.courseid || 0,
            filters: JSON.stringify(config.filters || {}),
        },
    };
    Promise.all([Promise.resolve(Ajax.call([request])[0]), strings()])
        .then(([response, str]) => {
            const payload = JSON.parse(response.data);
            body.textContent = '';
            const empty = (payload.type === 'chart' && !(payload.labels || []).length)
                || (payload.type === 'table' && !payload.rows.length);
            if (empty) {
                body.appendChild(el('div', 'text-muted text-center py-4', str.nodata));
                return;
            }
            if (payload.type === 'chart') {
                showChart(widget, body, payload, str);
            } else if (payload.type === 'kpi') {
                showKpi(body, payload, str);
            } else if (payload.type === 'table') {
                showTable(body, payload);
            }
            if (payload.truncated) {
                body.appendChild(el('div', 'small text-muted mt-1', str.truncatedshort));
            }
            return;
        })
        .catch((error) => {
            body.textContent = '';
            return strings().then((str) => {
                const box = el('div', 'alert alert-warning small mb-0', str.loadfailed);
                if (error && error.message) {
                    box.appendChild(el('div', 'text-muted', error.message));
                }
                body.appendChild(box);
                return;
            });
        });
};

/**
 * Start a dashboard.
 *
 * @param {string} uniqid Id of the dashboard's root element.
 */
export const init = (uniqid) => {
    const root = document.getElementById(uniqid);
    if (!root) {
        return;
    }
    let config = {};
    try {
        config = JSON.parse(root.dataset.config || '{}');
    } catch (e) {
        config = {};
    }
    const widgets = Array.from(root.querySelectorAll('.rd-widget')).filter((w) => w.dataset.type !== 'text');
    if (!('IntersectionObserver' in window)) {
        widgets.forEach((w) => loadWidget(w, config));
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                observer.unobserve(entry.target);
                loadWidget(entry.target, config);
            }
        });
    }, {rootMargin: '200px'});
    widgets.forEach((w) => observer.observe(w));
};
