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
 * Draw a widget payload (chart, number tile, table) into an element. Used by the dashboard,
 * the widget editor's live preview and the dashboard exports.
 *
 * All text from data is inserted with textContent, never as HTML.
 *
 * @module     local_reportsdash/render
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_strings as getStrings} from 'core/str';
import {renderChart, renderSparkline, numberFormatter} from 'local_reportsdash/chart/renderer';

const KEYS = ['nodata', 'other', 'truncatedshort', 'datatable', 'loadfailed', 'chartsummary', 'previousperiod',
    'editlayout', 'donelayout', 'layoutsaved', 'layoutsavefailed', 'exporting', 'exportfailed', 'exportedon',
    'preview', 'previewtext', 'previewchoose', 'availablecolumns', 'addwidget', 'editwidget', 'drillhint', 'drillclear',
    'drilllabel'];

let stringsPromise = null;

/**
 * Lang strings, fetched once.
 *
 * @returns {Promise<object>}
 */
export const strings = () => {
    if (!stringsPromise) {
        stringsPromise = Promise.resolve(getStrings(KEYS.map((key) => ({key, component: 'local_reportsdash'}))))
            .then((values) => KEYS.reduce((acc, key, i) => Object.assign(acc, {[key]: values[i]}), {}));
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
export const el = (tag, className = '', text = '') => {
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
 * Table version of chart data. To hide it visually, wrap it in a .sr-only block: a table itself
 * grows to fit its rows whatever its height, and would add a scrollbar.
 *
 * @param {object} payload
 * @param {string} caption
 * @param {string} className
 * @returns {HTMLTableElement}
 */
export const dataTable = (payload, caption, className = '') => {
    const fmt = numberFormatter();
    const table = el('table', className);
    table.appendChild(el('caption', '', caption));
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
 * Format a number tile value.
 *
 * @param {number|null} value
 * @param {object} payload
 * @returns {string}
 */
export const formatKpi = (value, payload) => {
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
 * Change against the previous period, or null.
 *
 * @param {object} payload
 * @param {object} str
 * @returns {{text: string, up: boolean, note: string}|null}
 */
export const kpiDelta = (payload, str) => {
    if (payload.previous === null || payload.previous === undefined || payload.value === null) {
        return null;
    }
    const diff = payload.value - payload.previous;
    const pct = payload.previous ? (diff / Math.abs(payload.previous)) * 100 : null;
    const up = diff >= 0;
    const arrow = up ? '▲' : '▼';
    const text = pct === null ? `${arrow} ${formatKpi(Math.abs(diff), payload)}` : `${arrow} ${Math.abs(pct).toFixed(1)}%`;
    return {text, up, note: str.previousperiod};
};

/**
 * Format one table cell.
 *
 * @param {*} v
 * @param {string} type Column type.
 * @returns {string}
 */
export const formatCell = (() => {
    let dateFmt = null;
    const fmt = numberFormatter();
    return (v, type) => {
        if (v === null || v === undefined) {
            return '';
        }
        if (type === 'timestamp') {
            // 0 means "never" in Moodle tables.
            if (!(+v > 0)) {
                return '';
            }
            dateFmt = dateFmt || new Intl.DateTimeFormat(document.documentElement.lang || undefined,
                {dateStyle: 'medium', timeStyle: 'short'});
            return dateFmt.format(new Date(+v * 1000));
        }
        if ((type === 'int' || type === 'float') && v !== '') {
            return fmt(v);
        }
        return String(v);
    };
})();

/**
 * Is there nothing to draw?
 *
 * @param {object} payload
 * @returns {boolean}
 */
export const isEmpty = (payload) => (payload.type === 'chart' && !(payload.labels || []).length)
    || (payload.type === 'table' && !(payload.rows || []).length);

/**
 * Render a payload into an element, replacing its content.
 *
 * @param {HTMLElement} body
 * @param {object} payload
 * @param {object} str Strings from strings().
 * @param {string} title Widget title, for the chart's accessible name.
 * @param {Function|null} onPick Called with the column and value when a chart point is clicked.
 * @returns {object[]} Chart.js instances created (to destroy before re-rendering).
 */
export const renderPayload = (body, payload, str, title = '', onPick = null) => {
    body.textContent = '';
    const charts = [];
    if (isEmpty(payload)) {
        body.appendChild(el('div', 'text-muted text-center py-4', str.nodata));
        return charts;
    }
    if (payload.type === 'chart') {
        const box = el('div', 'rd-chart');
        const canvas = el('canvas');
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', str.chartsummary.replace('{$a}', title));
        box.appendChild(canvas);
        body.appendChild(box);
        const hidden = el('div', 'sr-only visually-hidden');
        hidden.appendChild(dataTable(payload, str.datatable));
        body.appendChild(hidden);
        charts.push(renderChart(canvas, payload, {other: str.other}, onPick));
    } else if (payload.type === 'kpi') {
        const tile = el('div', 'rd-kpi');
        tile.appendChild(el('div', 'rd-kpi-value', formatKpi(payload.value, payload)));
        const delta = kpiDelta(payload, str);
        if (delta) {
            const node = el('div', 'rd-kpi-delta small ' + (delta.up ? 'up' : 'down'), delta.text);
            node.appendChild(el('span', 'text-muted ml-1 ms-1', delta.note));
            tile.appendChild(node);
        }
        body.appendChild(tile);
        if (payload.sparkline && payload.sparkline.labels && payload.sparkline.labels.length > 1) {
            const spark = el('div', 'rd-kpi-spark mt-2');
            const canvas = el('canvas');
            canvas.setAttribute('aria-hidden', 'true');
            spark.appendChild(canvas);
            tile.appendChild(spark);
            charts.push(renderSparkline(canvas, payload.sparkline));
        }
    } else if (payload.type === 'table') {
        const table = el('table', 'table table-sm table-striped rd-table mb-0');
        const head = table.createTHead().insertRow();
        payload.columns.forEach((c) => head.appendChild(el('th', '', c.name)));
        const tbody = table.createTBody();
        payload.rows.forEach((row) => {
            const tr = tbody.insertRow();
            row.forEach((v, i) => {
                const col = payload.columns[i];
                const type = col.type;
                const td = el('td', type === 'int' || type === 'float' ? 'text-right text-end' : '');
                const text = formatCell(v, type);
                // Text cells can be picked to filter the other widgets.
                if (onPick && payload.drill && type === 'text' && v !== null && v !== '') {
                    const pick = el('button', 'btn btn-link p-0 rd-pick', text);
                    pick.type = 'button';
                    pick.title = str.drillhint.replace('{$a}', text);
                    pick.addEventListener('click', () => onPick(col.name, String(v)));
                    td.appendChild(pick);
                } else {
                    td.textContent = text;
                }
                tr.appendChild(td);
            });
        });
        body.appendChild(table);
    }
    if (payload.truncated) {
        body.appendChild(el('div', 'small text-muted mt-1', str.truncatedshort));
    }
    return charts;
};

/**
 * Show an error in place of a widget.
 *
 * @param {HTMLElement} body
 * @param {object} str
 * @param {string} message
 */
export const renderError = (body, str, message = '') => {
    body.textContent = '';
    const box = el('div', 'alert alert-warning small mb-0', str.loadfailed);
    if (message) {
        box.appendChild(el('div', 'text-muted', message));
    }
    body.appendChild(box);
};
