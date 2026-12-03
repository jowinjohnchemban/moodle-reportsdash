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
 * Live preview in the widget form: as settings change, run them unsaved and draw the result,
 * and list the source's columns (click one to put it in the field you were editing).
 *
 * @module     local_reportsdash/widget_editor
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {strings, renderPayload, renderError, el} from 'local_reportsdash/render';

const DELAY = 450;

/** Fields that take one column name. */
const COLUMN_INPUTS = ['dimension', 'splitby', 'kpicolumn'];

/**
 * Form fields the preview needs, as a plain object.
 *
 * @param {HTMLFormElement} form
 * @returns {object}
 */
export const collect = (form) => {
    const out = {};
    Array.from(form.elements).forEach((field) => {
        const name = field.name;
        if (!name || name === 'sesskey' || name.startsWith('_qf__') || name.startsWith('mform_') || name.includes('[')) {
            return;
        }
        if (field.type === 'checkbox') {
            out[name] = field.checked ? 1 : 0;
        } else if (field.type === 'radio') {
            if (field.checked) {
                out[name] = field.value;
            }
        } else if (field.type !== 'hidden' || !(name in out)) {
            out[name] = field.value;
        }
    });
    return out;
};

/**
 * Show the source's columns as buttons, and offer them as suggestions in the column fields.
 *
 * @param {HTMLElement} root Modal root.
 * @param {object[]} columns [{name, type}]
 * @param {object} str
 * @param {function} lastField Returns the column field last focused.
 */
const showColumns = (root, columns, str, lastField) => {
    const region = root.querySelector('[data-region="rd-columns"]');
    if (!region) {
        return;
    }
    region.textContent = '';
    if (!columns.length) {
        return;
    }
    region.appendChild(el('span', 'text-muted mr-1 me-1', str.availablecolumns + ':'));
    columns.forEach((c) => {
        const chip = el('button', 'btn btn-sm btn-outline-secondary py-0 px-1 mr-1 me-1 mb-1 rd-column', c.name);
        chip.type = 'button';
        chip.title = c.type;
        chip.addEventListener('click', () => {
            const field = lastField();
            if (!field) {
                return;
            }
            if (field.tagName === 'TEXTAREA') {
                const agg = c.type === 'text' ? 'count' : 'sum';
                field.value = (field.value.trim() ? field.value.replace(/\s*$/, '\n') : '') + `${c.name}:${agg}`;
            } else {
                field.value = c.name;
            }
            field.dispatchEvent(new Event('change', {bubbles: true}));
            field.focus();
        });
        region.appendChild(chip);
    });

    let list = root.querySelector('datalist.rd-columns-list');
    if (!list) {
        list = el('datalist', 'rd-columns-list');
        list.id = 'rd-columns-' + Math.random().toString(36).slice(2);
        root.appendChild(list);
    }
    list.textContent = '';
    columns.forEach((c) => {
        const option = document.createElement('option');
        option.value = c.name;
        list.appendChild(option);
    });
    COLUMN_INPUTS.forEach((name) => {
        const input = root.querySelector(`input[name="${name}"]`);
        if (input) {
            input.setAttribute('list', list.id);
            input.setAttribute('autocomplete', 'off');
        }
    });
};

/**
 * Wire the preview to an open modal form.
 *
 * @param {object} modalForm core_form/modalform instance, already shown.
 * @param {object} dash Dashboard controller.
 * @param {number} widgetid 0 for a new widget.
 * @returns {Promise}
 */
export const attachPreview = (modalForm, dash, widgetid) => strings().then((str) => {
    const root = modalForm.modal.getRoot()[0];
    let timer = 0;
    let seq = 0;
    let charts = [];
    let last = null;

    const run = (attempt = 0) => {
        const form = root.querySelector('form');
        const region = root.querySelector('[data-region="rd-preview"]');
        if (!form || !region) {
            // The form is still loading.
            if (attempt < 20) {
                timer = setTimeout(() => run(attempt + 1), 250);
            }
            return;
        }
        const settings = collect(form);
        charts.forEach((c) => c.destroy());
        charts = [];
        if (settings.type === 'text') {
            region.textContent = '';
            region.appendChild(el('div', 'text-muted small', str.previewtext));
            return;
        }
        if (!parseInt(settings.sourceid || '0', 10)) {
            region.textContent = '';
            region.appendChild(el('div', 'text-muted small', str.previewchoose));
            return;
        }
        const mine = ++seq;
        region.classList.add('rd-busy');
        Promise.resolve(Ajax.call([{
            methodname: 'local_reportsdash_preview_widget',
            args: {
                dashid: dash.config.dashid,
                widgetid: widgetid || 0,
                courseid: dash.config.courseid || 0,
                filters: JSON.stringify(dash.config.filters || {}),
                settings: JSON.stringify(settings),
            },
        }])[0]).then((response) => {
            if (mine !== seq) {
                return;
            }
            region.classList.remove('rd-busy');
            if (response.error) {
                renderError(region, str, response.error);
            } else {
                charts = renderPayload(region, JSON.parse(response.data), str, settings.title || '');
            }
            showColumns(root, JSON.parse(response.columns || '[]'), str, () => last);
            return;
        }).catch((e) => {
            if (mine === seq) {
                region.classList.remove('rd-busy');
                renderError(region, str, e && e.message ? e.message : '');
            }
        });
    };

    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(run, DELAY);
    };

    root.addEventListener('focusin', (e) => {
        const t = e.target;
        if (t.name && (COLUMN_INPUTS.includes(t.name) || t.name === 'series')) {
            last = t;
        }
    });
    root.addEventListener('change', schedule);
    root.addEventListener('input', (e) => {
        if (e.target.matches('input[type="text"], textarea')) {
            schedule();
        }
    });
    // The form is drawn again after a failed save; preview again then.
    if (modalForm.events && modalForm.events.LOADED) {
        modalForm.addEventListener(modalForm.events.LOADED, schedule);
    }
    if (modalForm.events && modalForm.events.SERVER_VALIDATION_ERROR) {
        modalForm.addEventListener(modalForm.events.SERVER_VALIDATION_ERROR, schedule);
    }
    schedule();
});
