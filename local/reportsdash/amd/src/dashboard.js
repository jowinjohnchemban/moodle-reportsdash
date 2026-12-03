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
 * A dashboard on a page: loads each widget when it scrolls into view, applies the filter bar
 * without reloading (keeping the values in the URL), and starts the layout editor and the exports.
 *
 * @module     local_reportsdash/dashboard
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {strings, renderPayload, renderError, el} from 'local_reportsdash/render';

/** Filter bar fields, as in the page URL and in export links. */
const FILTER_FIELDS = ['period', 'startdate', 'enddate', 'filtercourse'];

/** Cross-filter fields: the column, the value picked and the widget it was picked in. */
const DRILL_FIELDS = ['drillcol', 'drillval', 'drillfrom'];

/**
 * Session key that re-opens edit mode after a reload.
 *
 * @param {number|string} dashid
 * @returns {string}
 */
export const resumeKey = (dashid) => `local_reportsdash_edit_${dashid}`;

/**
 * One dashboard on the page.
 */
export class Dashboard {

    /**
     * Constructor.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        try {
            this.config = JSON.parse(root.dataset.config || '{}');
        } catch (e) {
            this.config = {};
        }
        this.config.filters = this.config.filters || {};
        /** @type {Map<string, {payload: object|null, charts: object[], promise: Promise}>} */
        this.state = new Map();
        this.observer = null;
    }

    /**
     * Grid element.
     *
     * @returns {HTMLElement|null}
     */
    get grid() {
        return this.root.querySelector('.rd-grid');
    }

    /**
     * All widget cards.
     *
     * @returns {HTMLElement[]}
     */
    widgets() {
        return Array.from(this.root.querySelectorAll('.rd-widget'));
    }

    /**
     * Widgets that load data (all but text).
     *
     * @returns {HTMLElement[]}
     */
    dataWidgets() {
        return this.widgets().filter((w) => w.dataset.type !== 'text');
    }

    /**
     * Fetch and draw one widget.
     *
     * @param {HTMLElement} widget
     * @returns {Promise}
     */
    load(widget) {
        const id = widget.dataset.widgetid;
        this.destroy(id);
        const body = widget.querySelector('.rd-body');
        const title = (widget.querySelector('h3') || {}).textContent || '';
        const request = {
            methodname: 'local_reportsdash_get_widget_data',
            args: {
                widgetid: parseInt(id, 10),
                courseid: this.config.courseid || 0,
                filters: JSON.stringify(this.config.filters),
            },
        };
        const entry = {payload: null, charts: [], promise: null};
        entry.promise = Promise.all([Promise.resolve(Ajax.call([request])[0]), strings()])
            .then(([response, str]) => {
                entry.payload = JSON.parse(response.data);
                entry.charts = renderPayload(body, entry.payload, str, title.trim(),
                    (column, value) => this.pick(parseInt(id, 10), column, value));
                this.addKpiIcon(widget, body);
                this.bindPng(widget, entry);
                return entry;
            })
            .catch((error) => strings().then((str) => {
                renderError(body, str, error && error.message ? error.message : '');
                return entry;
            }));
        this.state.set(id, entry);
        return entry.promise;
    }

    /**
     * Destroy the charts of a widget before it is drawn again.
     *
     * @param {string} id
     */
    destroy(id) {
        const old = this.state.get(id);
        if (old) {
            old.charts.forEach((c) => c.destroy());
            this.state.delete(id);
        }
    }

    /**
     * Put the KPI tile's icon (rendered by the server in a template element) beside the number.
     *
     * @param {HTMLElement} widget
     * @param {HTMLElement} body
     */
    addKpiIcon(widget, body) {
        const icon = widget.querySelector('template[data-region="kpiicon"]');
        const tile = body.querySelector('.rd-kpi');
        if (icon && tile) {
            const holder = el('div', 'rd-kpi-icon');
            holder.setAttribute('aria-hidden', 'true');
            holder.appendChild(icon.content.cloneNode(true));
            tile.classList.add('rd-kpi-hasicon');
            tile.insertBefore(holder, tile.firstChild);
        }
    }

    /**
     * The widget's "download chart image" button.
     *
     * @param {HTMLElement} widget
     * @param {object} entry
     */
    bindPng(widget, entry) {
        const png = widget.querySelector('[data-action="png"]');
        if (!png) {
            return;
        }
        png.hidden = !(entry.payload && entry.payload.type === 'chart' && entry.charts.length);
        png.onclick = () => {
            const title = (widget.querySelector('h3') || {}).textContent || 'chart';
            const a = document.createElement('a');
            a.href = entry.charts[0].toBase64Image('image/png', 1);
            a.download = title.trim() + '.png';
            a.click();
        };
    }

    /**
     * Load widgets as they scroll into view.
     */
    observe() {
        let pending = this.dataWidgets().filter((w) => !this.state.has(w.dataset.widgetid));
        if (!('IntersectionObserver' in window)) {
            pending.forEach((w) => this.load(w));
            return;
        }
        // Widgets already on screen load straight away; the rest when scrolled near.
        const margin = 200;
        const onScreen = (w) => {
            const r = w.getBoundingClientRect();
            return r.bottom > -margin && r.top < window.innerHeight + margin && (r.width || r.height);
        };
        pending.filter(onScreen).forEach((w) => this.load(w));
        pending = pending.filter((w) => !this.state.has(w.dataset.widgetid));
        if (!this.observer) {
            this.observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        this.observer.unobserve(entry.target);
                        if (!this.state.has(entry.target.dataset.widgetid)) {
                            this.load(entry.target);
                        }
                    }
                });
            }, {rootMargin: '200px'});
        }
        pending.forEach((w) => this.observer.observe(w));
    }

    /**
     * Load every widget now (for exports) and wait for all of them.
     *
     * @returns {Promise<Map>}
     */
    loadAll() {
        const promises = this.dataWidgets().map((w) => {
            const entry = this.state.get(w.dataset.widgetid);
            if (this.observer) {
                this.observer.unobserve(w);
            }
            return entry ? entry.promise : this.load(w);
        });
        return Promise.all(promises).then(() => this.state);
    }

    /**
     * Draw all widgets again, e.g. after the filters changed.
     */
    reload() {
        this.dataWidgets().forEach((w) => {
            this.destroy(w.dataset.widgetid);
            const body = w.querySelector('.rd-body');
            body.textContent = '';
            const loading = el('div', 'rd-loading text-center text-muted py-4');
            loading.appendChild(el('span', 'spinner-border spinner-border-sm'));
            body.appendChild(loading);
            const png = w.querySelector('[data-action="png"]');
            if (png) {
                png.hidden = true;
            }
        });
        if (this.observer) {
            this.observer.disconnect();
            this.observer = null;
        }
        this.observe();
    }

    /**
     * Use the current filters: put them in the URL and the download links, show the cross-filter, redraw.
     */
    applyFilters() {
        const filters = this.config.filters;
        const setParams = (target) => FILTER_FIELDS.concat(DRILL_FIELDS).forEach((name) => {
            if (filters[name] !== undefined && filters[name] !== '') {
                target.searchParams.set(name, filters[name]);
            } else {
                target.searchParams.delete(name);
            }
        });
        if (window.history && window.URL) {
            const url = new URL(window.location.href);
            setParams(url);
            window.history.replaceState(null, '', url.toString());
            this.root.querySelectorAll('a[data-action="csv"], a[data-action="excel"], a[data-action="details"]').forEach((a) => {
                const link = new URL(a.href, window.location.href);
                setParams(link);
                a.href = link.toString();
            });
        }
        this.showDrill();
        this.reload();
    }

    /**
     * Apply the filter bar without reloading the page. The cross-filter stays.
     */
    bindFilters() {
        const form = this.root.querySelector('.rd-filters');
        if (!form || !window.history || !window.URL) {
            return;
        }
        const period = form.elements.period;
        const dates = form.querySelector('[data-region="customdates"]');
        const apply = form.querySelector('.rd-apply');
        const isCustom = () => !period || period.value === 'custom';
        // Choices apply at once; only own dates need the Apply button.
        const showDates = () => {
            if (dates) {
                dates.hidden = !isCustom();
            }
            if (apply) {
                apply.hidden = !isCustom() || !dates;
            }
        };
        showDates();
        form.addEventListener('change', (e) => {
            if (e.target.name === 'period') {
                showDates();
                if (isCustom()) {
                    const start = form.elements.startdate;
                    if (start) {
                        start.focus();
                    }
                    return;
                }
            }
            if (e.target.name === 'period' || e.target.name === 'filtercourse') {
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    form.dispatchEvent(new Event('submit', {cancelable: true}));
                }
            }
        });
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const filters = {};
            FILTER_FIELDS.forEach((name) => {
                const field = form.elements[name];
                if ((name === 'startdate' || name === 'enddate') && !isCustom()) {
                    return;
                }
                if (field && field.value && field.value !== '0') {
                    filters[name] = field.value;
                }
            });
            DRILL_FIELDS.forEach((name) => {
                if (this.config.filters[name] !== undefined) {
                    filters[name] = this.config.filters[name];
                }
            });
            this.config.filters = filters;
            this.applyFilters();
        });
    }

    /**
     * A value was picked in a widget: show only rows with that value in the other widgets.
     * Picking the same value again removes the filter.
     *
     * @param {number} widgetid
     * @param {string} column
     * @param {string} value
     */
    pick(widgetid, column, value) {
        const f = this.config.filters;
        const same = f.drillcol === column && f.drillval === value && parseInt(f.drillfrom, 10) === widgetid;
        DRILL_FIELDS.forEach((name) => delete f[name]);
        if (!same) {
            f.drillcol = column;
            f.drillval = value;
            f.drillfrom = widgetid;
        }
        this.applyFilters();
    }

    /**
     * Show the cross-filter as a chip with a button to remove it, and mark the widget it came from.
     */
    showDrill() {
        const bar = this.root.querySelector('[data-region="drill"]');
        const f = this.config.filters;
        const active = f.drillcol !== undefined && f.drillval !== undefined;
        this.widgets().forEach((w) => w.classList.toggle('rd-drill-source',
            active && parseInt(w.dataset.widgetid, 10) === parseInt(f.drillfrom, 10)));
        if (!bar) {
            return;
        }
        bar.textContent = '';
        bar.hidden = !active;
        if (!active) {
            return;
        }
        strings().then((str) => {
            bar.textContent = '';
            bar.appendChild(el('span', 'small text-muted mr-2 me-2', str.drilllabel));
            const chip = el('span', 'badge badge-info bg-info text-dark rd-drill d-inline-flex align-items-center');
            chip.appendChild(el('span', '', `${f.drillcol}: ${f.drillval}`));
            const clear = el('button', 'btn btn-link btn-sm p-0 ml-2 ms-2 rd-drill-clear', '×');
            clear.type = 'button';
            clear.setAttribute('aria-label', str.drillclear);
            clear.title = str.drillclear;
            clear.addEventListener('click', () => {
                DRILL_FIELDS.forEach((name) => delete this.config.filters[name]);
                this.applyFilters();
            });
            chip.appendChild(clear);
            bar.appendChild(chip);
            return bar;
        }).catch(Notification.exception);
    }

    /**
     * Header buttons: export, edit layout, add and edit widgets. Their modules load on first use.
     */
    bindActions() {
        this.root.addEventListener('click', (e) => {
            const button = e.target.closest('[data-action]');
            if (!button || !this.root.contains(button)) {
                return;
            }
            const action = button.dataset.action;
            if (action === 'info') {
                // Touch screens have no hover title: show the note under the header instead.
                e.preventDefault();
                const note = button.closest('.rd-widget').querySelector('[data-region="info"]');
                if (note) {
                    note.hidden = !note.hidden;
                    button.setAttribute('aria-expanded', note.hidden ? 'false' : 'true');
                }
            } else if (action.startsWith('export-')) {
                e.preventDefault();
                import('local_reportsdash/export')
                    .then((m) => m.exportDashboard(this, action.substring(7)))
                    .catch(Notification.exception);
            } else if (action === 'editlayout') {
                e.preventDefault();
                import('local_reportsdash/editor').then((m) => m.toggle(this)).catch(Notification.exception);
            } else if (action === 'addwidget' || action === 'editwidget') {
                e.preventDefault();
                const widget = button.closest('.rd-widget');
                import('local_reportsdash/editor')
                    .then((m) => m.openWidgetForm(this, widget ? parseInt(widget.dataset.widgetid, 10) : 0))
                    .catch(Notification.exception);
            }
        });
    }

    /**
     * Start.
     */
    start() {
        this.showDrill();
        this.observe();
        this.bindFilters();
        this.bindActions();
        if (this.config.canedit && window.sessionStorage && window.sessionStorage.getItem(resumeKey(this.config.dashid))) {
            window.sessionStorage.removeItem(resumeKey(this.config.dashid));
            import('local_reportsdash/editor').then((m) => m.toggle(this)).catch(Notification.exception);
        }
    }
}

/**
 * Start a dashboard.
 *
 * @param {string} uniqid Id of the dashboard's root element.
 */
export const init = (uniqid) => {
    const root = document.getElementById(uniqid);
    if (!root || root.dataset.started) {
        return;
    }
    root.dataset.started = '1';
    new Dashboard(root).start();
};
