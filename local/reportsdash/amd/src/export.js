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
 * Export a whole dashboard as it looks on screen: an image (PNG), a PDF (A4 landscape pages,
 * split between widget rows), a standalone HTML file (charts as images, data as tables), or print.
 *
 * Everything happens in the browser from the widgets already drawn, so the export shows exactly
 * the data the viewer is allowed to see, with the current filters.
 *
 * @module     local_reportsdash/export
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {add as addToast} from 'core/toast';
import {strings, dataTable, formatKpi, kpiDelta, formatCell} from 'local_reportsdash/render';
import {buildPdf} from 'local_reportsdash/pdf';

const PAD = 16;
const HEADER = 64;
const MAX_CANVAS = 16000;
const MAX_WORDS = 6000;

/**
 * Is a colour fully transparent?
 *
 * @param {string} c
 * @returns {boolean}
 */
const transparent = (c) => !c || c === 'transparent' || /rgba\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*,\s*0\s*\)/.test(c);

/**
 * Background of the page behind the dashboard.
 *
 * @param {HTMLElement} node
 * @returns {string}
 */
const backgroundOf = (node) => {
    for (let n = node; n && n.nodeType === 1; n = n.parentElement) {
        const bg = getComputedStyle(n).backgroundColor;
        if (!transparent(bg)) {
            return bg;
        }
    }
    return '#ffffff';
};

/**
 * Canvas font for an element.
 *
 * @param {CSSStyleDeclaration} cs
 * @returns {string}
 */
const fontOf = (cs) => `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;

/**
 * Rounded rectangle path.
 *
 * @param {CanvasRenderingContext2D} ctx
 * @param {number} x
 * @param {number} y
 * @param {number} w
 * @param {number} h
 * @param {number} r
 */
const roundRect = (ctx, x, y, w, h, r) => {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
};

/**
 * Is the element shown (not hidden, not screen-reader only)?
 *
 * @param {HTMLElement} node
 * @returns {boolean}
 */
const visible = (node) => !node.closest('.sr-only, .visually-hidden, [hidden], details:not([open]) > :not(summary)')
    && node.getClientRects().length > 0;

/**
 * Paint the text of an element subtree at its on-screen positions, line by line.
 *
 * @param {CanvasRenderingContext2D} ctx
 * @param {HTMLElement} root
 * @param {function} at Converts a DOMRect to canvas coordinates {x, y}.
 * @param {object} budget {words: number} shared limit.
 */
const paintText = (ctx, root, at, budget) => {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const range = document.createRange();
    for (let node = walker.nextNode(); node && budget.words > 0; node = walker.nextNode()) {
        const parent = node.parentElement;
        if (!parent || !node.textContent.trim() || !visible(parent) || parent.closest('canvas, script, style')) {
            continue;
        }
        const cs = getComputedStyle(parent);
        ctx.font = fontOf(cs);
        ctx.fillStyle = cs.color;
        ctx.textBaseline = 'middle';
        // Group words into the lines the browser laid out.
        const text = node.textContent;
        const re = /\S+/g;
        let line = null;
        const flush = () => {
            if (line) {
                const p = at(line.rect);
                ctx.fillText(line.text, p.x, p.y + line.rect.height / 2);
            }
        };
        let m;
        while ((m = re.exec(text)) && budget.words-- > 0) {
            range.setStart(node, m.index);
            range.setEnd(node, m.index + m[0].length);
            const rect = range.getBoundingClientRect();
            if (!rect.width && !rect.height) {
                continue;
            }
            if (line && Math.abs(rect.top - line.rect.top) < rect.height / 2) {
                line.text += text.substring(line.end, m.index) + m[0];
                line.end = m.index + m[0].length;
            } else {
                flush();
                line = {text: m[0], rect, end: m.index + m[0].length};
            }
        }
        flush();
    }
};

/**
 * Paint backgrounds of elements inside a widget (table header, striped rows, alerts).
 *
 * @param {CanvasRenderingContext2D} ctx
 * @param {HTMLElement} root
 * @param {function} at
 */
const paintBackgrounds = (ctx, root, at) => {
    root.querySelectorAll('*').forEach((node) => {
        if (node.tagName === 'CANVAS' || !visible(node)) {
            return;
        }
        const bg = getComputedStyle(node).backgroundColor;
        if (transparent(bg)) {
            return;
        }
        const r = node.getBoundingClientRect();
        const p = at(r);
        ctx.fillStyle = bg;
        ctx.fillRect(p.x, p.y, r.width, r.height);
    });
};

/**
 * Filter summary and export date for the header line.
 *
 * @param {object} dash
 * @param {object} str
 * @returns {string}
 */
const metaLine = (dash, str) => {
    const parts = [str.exportedon.replace('{$a}', new Date().toLocaleString(document.documentElement.lang || undefined))];
    const form = dash.root.querySelector('.rd-filters');
    if (form) {
        const period = form.elements.period;
        const start = form.elements.startdate ? form.elements.startdate.value : '';
        const end = form.elements.enddate ? form.elements.enddate.value : '';
        if (period && period.value !== 'custom') {
            parts.push(period.options[period.selectedIndex].textContent);
        } else if (start || end) {
            parts.push(`${start || '…'} – ${end || '…'}`);
        }
        const course = form.elements.filtercourse;
        if (course && course.value && course.value !== '0') {
            parts.push(course.options[course.selectedIndex].textContent);
        }
    }
    return parts.join(' · ');
};

/**
 * Draw every chart in its final state now: stop running animations and redraw without animation, so
 * reading the canvas does not catch a cleared or half-animated frame.
 *
 * @param {object} dash
 */
const settleCharts = (dash) => dash.state.forEach((entry) => entry.charts.forEach((chart) => {
    const animation = chart.options.animation;
    chart.stop();
    chart.options.animation = false;
    chart.update();
    chart.options.animation = animation;
}));

/**
 * Draw the dashboard into a canvas.
 *
 * @param {object} dash
 * @param {object} str
 * @returns {{canvas: HTMLCanvasElement, breaks: number[], background: string}}
 */
export const snapshot = (dash, str) => {
    settleCharts(dash);

    const grid = dash.grid;
    const gridRect = grid.getBoundingClientRect();
    const widgets = dash.widgets();
    const bottom = widgets.reduce((m, w) => Math.max(m, w.getBoundingClientRect().bottom - gridRect.top), 0);
    const width = Math.ceil(gridRect.width + 2 * PAD);
    const height = Math.ceil(HEADER + bottom + PAD);
    const scale = Math.max(1, Math.min(2, MAX_CANVAS / height, MAX_CANVAS / width));

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);
    const at = (r) => ({x: r.left - gridRect.left + PAD, y: r.top - gridRect.top + HEADER});

    const background = backgroundOf(dash.root);
    const rootStyle = getComputedStyle(dash.root);
    ctx.fillStyle = background;
    ctx.fillRect(0, 0, width, height);

    // Title and export details.
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = rootStyle.color;
    ctx.font = `600 20px ${rootStyle.fontFamily}`;
    ctx.fillText(dash.config.name || document.title, PAD, 30);
    ctx.font = `400 12px ${rootStyle.fontFamily}`;
    ctx.globalAlpha = 0.7;
    ctx.fillText(metaLine(dash, str), PAD, 50);
    ctx.globalAlpha = 1;

    const budget = {words: MAX_WORDS};
    widgets.forEach((widget) => {
        const r = widget.getBoundingClientRect();
        const p = at(r);
        const cs = getComputedStyle(widget);
        const radius = parseFloat(cs.borderTopLeftRadius) || 0;
        roundRect(ctx, p.x, p.y, r.width, r.height, radius);
        ctx.fillStyle = transparent(cs.backgroundColor) ? background : cs.backgroundColor;
        ctx.fill();
        ctx.lineWidth = 1;
        ctx.strokeStyle = cs.borderTopColor;
        ctx.stroke();

        ctx.save();
        roundRect(ctx, p.x, p.y, r.width, r.height, radius);
        ctx.clip();
        const header = widget.querySelector('.card-header');
        if (header) {
            const hs = getComputedStyle(header);
            const hr = header.getBoundingClientRect();
            const hp = at(hr);
            if (!transparent(hs.backgroundColor)) {
                ctx.fillStyle = hs.backgroundColor;
                ctx.fillRect(hp.x, hp.y, hr.width, hr.height);
            }
            ctx.fillStyle = hs.borderBottomColor;
            ctx.fillRect(hp.x, hp.y + hr.height - 1, hr.width, 1);
            const title = header.querySelector('h3');
            if (title) {
                paintText(ctx, title, at, budget);
            }
        }
        const body = widget.querySelector('.rd-body');
        if (body) {
            const br = body.getBoundingClientRect();
            const bp = at(br);
            ctx.save();
            ctx.beginPath();
            ctx.rect(bp.x, bp.y, br.width, br.height);
            ctx.clip();
            paintBackgrounds(ctx, body, at);
            body.querySelectorAll('canvas').forEach((c) => {
                const cr = c.getBoundingClientRect();
                if (cr.width && cr.height) {
                    const cp = at(cr);
                    ctx.drawImage(c, cp.x, cp.y, cr.width, cr.height);
                }
            });
            paintText(ctx, body, at, budget);
            ctx.restore();
        }
        ctx.restore();
    });

    // Lines between widget rows where a page can break without cutting a widget.
    const spans = widgets.map((w) => {
        const r = w.getBoundingClientRect();
        return [r.top - gridRect.top + HEADER, r.bottom - gridRect.top + HEADER];
    });
    const breaks = [...new Set(spans.map(([, b]) => b + PAD / 2)
        .filter((y) => !spans.some(([t, b]) => t < y && y < b))
        .map((y) => Math.round(y * scale)))];
    return {canvas, breaks, background};
};

/**
 * Offer a file for download.
 *
 * @param {Blob} blob
 * @param {string} filename
 */
const download = (blob, filename) => {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 10000);
};

/**
 * File name from the dashboard name and today's date.
 *
 * @param {object} dash
 * @param {string} ext
 * @returns {string}
 */
const filename = (dash, ext) => {
    const base = (dash.config.name || 'dashboard').replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'dashboard';
    const d = new Date();
    const day = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    return `${base} ${day}.${ext}`;
};

/**
 * Base64 data URL to bytes.
 *
 * @param {string} dataUrl
 * @returns {Uint8Array}
 */
const dataUrlBytes = (dataUrl) => {
    const bin = atob(dataUrl.substring(dataUrl.indexOf(',') + 1));
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) {
        out[i] = bin.charCodeAt(i);
    }
    return out;
};

/** Styles of the standalone HTML file. */
const HTML_CSS = `
*{box-sizing:border-box}body{margin:0;padding:24px;font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
header h1{font-size:22px;margin:0 0 4px}header p{margin:0 0 16px;opacity:.7;font-size:12px}
.grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));grid-auto-rows:60px;gap:16px}
.card{border:1px solid rgba(127,127,127,.35);border-radius:6px;display:flex;flex-direction:column;min-width:0;min-height:0;
overflow:hidden}.card h2{font-size:15px;margin:0;padding:8px 12px;border-bottom:1px solid rgba(127,127,127,.35)}
.body{flex:1 1 auto;min-height:0;overflow:auto;padding:8px}.body>img{display:block;max-width:100%;max-height:100%;
margin:auto}.kpi{font-size:36px;font-weight:600}.up{color:#357a32}.down{color:#ca3120}.muted{opacity:.7;font-size:12px}
table{border-collapse:collapse;width:100%;font-size:13px}th,td{padding:3px 6px;border-bottom:1px solid rgba(127,127,127,.25);
text-align:left}td.num{text-align:right}details{margin-top:6px;font-size:12px}
@media (max-width:767px){.grid{grid-template-columns:1fr}.card{grid-column:1/-1!important;grid-row:auto!important;
min-height:240px}}@media print{body{padding:0}.card{break-inside:avoid}}`;

/**
 * Build the standalone HTML file.
 *
 * @param {object} dash
 * @param {object} str
 * @returns {string}
 */
export const buildHtml = (dash, str) => {
    settleCharts(dash);
    const name = dash.config.name || document.title;
    const doc = document.implementation.createHTMLDocument(name);
    const make = (tag, text = '', className = '') => {
        const node = doc.createElement(tag);
        if (text) {
            node.textContent = text;
        }
        if (className) {
            node.className = className;
        }
        return node;
    };
    doc.documentElement.lang = document.documentElement.lang || 'en';
    const meta = doc.createElement('meta');
    meta.setAttribute('charset', 'utf-8');
    doc.head.prepend(meta);
    const viewport = doc.createElement('meta');
    viewport.name = 'viewport';
    viewport.content = 'width=device-width, initial-scale=1';
    doc.head.appendChild(viewport);
    const style = make('style');
    style.textContent = HTML_CSS;
    doc.head.appendChild(style);
    const rootStyle = getComputedStyle(dash.root);
    doc.body.style.background = backgroundOf(dash.root);
    doc.body.style.color = rootStyle.color;

    const header = make('header');
    header.appendChild(make('h1', name));
    header.appendChild(make('p', metaLine(dash, str)));
    doc.body.appendChild(header);

    const grid = make('main', '', 'grid');
    dash.widgets().forEach((widget) => {
        const item = widget.closest('.rd-item') || widget;
        const section = make('section', '', 'card');
        section.style.gridColumn = item.style.gridColumn;
        section.style.gridRow = item.style.gridRow;
        const title = (widget.querySelector('h3') || {}).textContent || '';
        section.appendChild(make('h2', title.trim()));
        const body = make('div', '', 'body');
        const entry = dash.state.get(widget.dataset.widgetid);
        const payload = entry && entry.payload;
        if (widget.dataset.type === 'text') {
            const text = widget.querySelector('.rd-text');
            body.innerHTML = text ? text.innerHTML : '';
        } else if (!payload) {
            body.appendChild(make('p', (widget.querySelector('.rd-body') || {}).textContent || '', 'muted'));
        } else if (payload.type === 'chart' && entry.charts.length) {
            const img = make('img');
            img.src = entry.charts[0].toBase64Image('image/png', 1);
            img.alt = title.trim();
            body.appendChild(img);
            const details = make('details');
            details.appendChild(make('summary', str.datatable));
            details.appendChild(doc.importNode(dataTable(payload, str.datatable, ''), true));
            section.appendChild(body);
            section.appendChild(details);
        } else if (payload.type === 'kpi') {
            body.appendChild(make('div', formatKpi(payload.value, payload), 'kpi'));
            const delta = kpiDelta(payload, str);
            if (delta) {
                const d = make('div', delta.text + ' ', delta.up ? 'up' : 'down');
                d.appendChild(make('span', delta.note, 'muted'));
                body.appendChild(d);
            }
            if (entry.charts[0]) {
                const img = make('img');
                img.src = entry.charts[0].toBase64Image('image/png', 1);
                img.alt = '';
                img.style.height = '48px';
                body.appendChild(img);
            }
        } else if (payload.type === 'table') {
            const table = make('table');
            const head = table.createTHead().insertRow();
            payload.columns.forEach((c) => head.appendChild(make('th', c.name)));
            const tbody = table.createTBody();
            payload.rows.forEach((row) => {
                const tr = tbody.insertRow();
                row.forEach((v, i) => {
                    const type = payload.columns[i].type;
                    tr.appendChild(make('td', formatCell(v, type), type === 'int' || type === 'float' ? 'num' : ''));
                });
            });
            body.appendChild(table);
        } else {
            body.appendChild(make('p', str.nodata, 'muted'));
        }
        if (!section.contains(body)) {
            section.appendChild(body);
        }
        grid.appendChild(section);
    });
    doc.body.appendChild(grid);
    return '<!DOCTYPE html>\n' + doc.documentElement.outerHTML;
};

/**
 * Export the dashboard.
 *
 * @param {object} dash Dashboard controller.
 * @param {string} format png, pdf, html or print.
 * @returns {Promise}
 */
export const exportDashboard = (dash, format) => strings()
    .then((str) => {
        addToast(str.exporting);
        return dash.loadAll().then(() => {
            if (format === 'print') {
                window.print();
                return;
            }
            if (format === 'html') {
                download(new Blob([buildHtml(dash, str)], {type: 'text/html'}), filename(dash, 'html'));
                return;
            }
            const shot = snapshot(dash, str);
            if (format === 'pdf') {
                const bytes = dataUrlBytes(shot.canvas.toDataURL('image/jpeg', 0.92));
                const pdf = buildPdf({bytes, width: shot.canvas.width, height: shot.canvas.height}, shot.breaks,
                    dash.config.name || '');
                download(new Blob([pdf], {type: 'application/pdf'}), filename(dash, 'pdf'));
                return;
            }
            shot.canvas.toBlob((blob) => download(blob, filename(dash, 'png')), 'image/png');
        });
    })
    .catch((e) => strings().then((str) => Notification.alert('', str.exportfailed + (e && e.message ? ' ' + e.message : ''))));
