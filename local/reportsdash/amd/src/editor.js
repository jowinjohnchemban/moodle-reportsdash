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
 * Canvas editor: drag widgets by their header and resize them from the edges (gridstack.js),
 * saving the layout as you go; add and edit widgets in a modal form with a live preview.
 *
 * @module     local_reportsdash/editor
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import ModalForm from 'core_form/modalform';
import Notification from 'core/notification';
import {get_string as getString} from 'core/str';
import GridStackModule from 'local_reportsdash/vendor/gridstack-lazy';
import {strings} from 'local_reportsdash/render';
import {resumeKey} from 'local_reportsdash/dashboard';
import {attachPreview} from 'local_reportsdash/widget_editor';

const GridStack = GridStackModule.GridStack || GridStackModule;

/** Grid geometry shared with styles.css: rows of 60px with 16px gaps. */
const CELL_HEIGHT = 76;
const MARGIN = 8;
const SAVE_DELAY = 600;

/** @type {WeakMap<object, {grid: object, timer: number}>} */
const editors = new WeakMap();

/**
 * Show a short status next to the "Edit layout" button.
 *
 * @param {object} dash
 * @param {string} text
 * @param {boolean} failed
 */
const status = (dash, text, failed = false) => {
    const node = dash.root.querySelector('[data-region="layoutstatus"]');
    if (node) {
        node.textContent = text;
        node.classList.toggle('text-danger', failed);
    }
};

/**
 * Current positions of all widgets.
 *
 * @param {object} grid GridStack instance.
 * @returns {object[]}
 */
const currentLayout = (grid) => grid.save(false).map((n) => ({id: parseInt(n.id, 10), x: n.x, y: n.y, w: n.w, h: n.h}));

/**
 * Save the layout now.
 *
 * @param {object} dash
 * @returns {Promise}
 */
const saveNow = (dash) => {
    const editor = editors.get(dash);
    if (!editor) {
        return Promise.resolve();
    }
    clearTimeout(editor.timer);
    const layout = currentLayout(editor.grid);
    return Promise.all([Promise.resolve(Ajax.call([{
        methodname: 'local_reportsdash_save_layout',
        args: {dashid: dash.config.dashid, layout: JSON.stringify(layout)},
    }])[0]), strings()])
        .then(([, str]) => {
            status(dash, str.layoutsaved);
            return layout;
        })
        .catch((e) => strings().then((str) => {
            status(dash, str.layoutsavefailed, true);
            Notification.exception(e);
            return null;
        }));
};

/**
 * Put the view-mode CSS grid placement back from the gridstack attributes.
 *
 * @param {HTMLElement} item
 */
const applyCssPlacement = (item) => {
    const x = parseInt(item.getAttribute('gs-x') || '0', 10);
    const y = parseInt(item.getAttribute('gs-y') || '0', 10);
    const w = parseInt(item.getAttribute('gs-w') || '6', 10);
    const h = parseInt(item.getAttribute('gs-h') || '4', 10);
    ['position', 'top', 'left', 'width', 'height', 'min-width', 'min-height'].forEach((p) => item.style.removeProperty(p));
    item.style.gridColumn = `${x + 1} / span ${w}`;
    item.style.gridRow = `${y + 1} / span ${h}`;
    item.style.setProperty('--rd-h', String(h));
};

/**
 * Enter edit mode.
 *
 * @param {object} dash
 * @param {object} str
 */
const start = (dash, str) => {
    const gridEl = dash.grid;
    if (!gridEl) {
        return;
    }
    dash.root.classList.add('rd-editing');
    gridEl.classList.add('grid-stack');
    // The page carries the placement as valid data-gs-* attributes; gridstack reads gs-*.
    gridEl.querySelectorAll('.grid-stack-item').forEach((item) => {
        ['id', 'x', 'y', 'w', 'h'].forEach((k) => {
            const value = item.getAttribute('data-gs-' + k);
            if (value !== null && !item.hasAttribute('gs-' + k)) {
                item.setAttribute('gs-' + k, value);
            }
        });
    });
    const grid = GridStack.init({
        column: 12,
        cellHeight: CELL_HEIGHT,
        margin: MARGIN,
        'float': true,
        animate: true,
        handle: '.rd-drag',
        resizable: {handles: 'e, se, s, sw, w'},
        draggable: {cancel: 'a, button, input, select, textarea'},
    }, gridEl);
    const editor = {grid, timer: 0};
    editors.set(dash, editor);
    grid.on('change', () => {
        clearTimeout(editor.timer);
        editor.timer = setTimeout(() => saveNow(dash), SAVE_DELAY);
    });
    const button = dash.root.querySelector('[data-action="editlayout"]');
    if (button) {
        button.setAttribute('aria-pressed', 'true');
        button.querySelector('[data-region="label"]').textContent = str.donelayout;
    }
    status(dash, '');
};

/**
 * Leave edit mode, saving first.
 *
 * @param {object} dash
 * @param {object} str
 * @returns {Promise}
 */
const stop = (dash, str) => saveNow(dash).then(() => {
    const editor = editors.get(dash);
    if (!editor) {
        return;
    }
    editors.delete(dash);
    editor.grid.destroy(false);
    const gridEl = dash.grid;
    gridEl.classList.remove('grid-stack');
    gridEl.removeAttribute('style');
    gridEl.querySelectorAll('.ui-resizable-handle').forEach((h) => h.remove());
    gridEl.querySelectorAll('.rd-item').forEach(applyCssPlacement);
    dash.root.classList.remove('rd-editing');
    const button = dash.root.querySelector('[data-action="editlayout"]');
    if (button) {
        button.setAttribute('aria-pressed', 'false');
        button.querySelector('[data-region="label"]').textContent = str.editlayout;
    }
    return;
});

/**
 * Turn edit mode on or off.
 *
 * @param {object} dash
 * @returns {Promise}
 */
export const toggle = (dash) => strings().then((str) => {
    if (editors.has(dash)) {
        return stop(dash, str);
    }
    start(dash, str);
    return null;
}).catch(Notification.exception);

/**
 * Add (widgetid 0) or edit a widget in a modal form with a live preview. Saving reloads the page,
 * staying in edit mode if it was on.
 *
 * @param {object} dash
 * @param {number} widgetid
 * @returns {Promise}
 */
export const openWidgetForm = (dash, widgetid) => Promise.all([strings(), getString('savechanges', 'core')])
    .then(([str, save]) => {
        const editing = editors.has(dash);
        const form = new ModalForm({
            formClass: 'local_reportsdash\\form\\widget_form',
            args: widgetid ? {id: widgetid} : {dashid: dash.config.dashid},
            modalConfig: {title: widgetid ? str.editwidget : str.addwidget, large: true},
            saveButtonText: save,
            returnFocus: document.activeElement,
        });
        form.addEventListener(form.events.FORM_SUBMITTED, () => {
            // Never resolved: the page is replaced. Tells Behat to wait for the reload.
            M.util.js_pending('local_reportsdash/editor:reload');
            const reload = () => {
                if (editing && window.sessionStorage) {
                    window.sessionStorage.setItem(resumeKey(dash.config.dashid), '1');
                }
                window.location.reload();
            };
            if (editing) {
                saveNow(dash).then(reload).catch(reload);
            } else {
                reload();
            }
        });
        return form.show().then(() => attachPreview(form, dash, widgetid));
    })
    .catch(Notification.exception);
