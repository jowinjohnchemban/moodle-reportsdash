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
 * Copy a prompt for an AI assistant: the plugin's SQL guide plus what the report should show.
 *
 * @module     local_reportsdash/ai_helper
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Put text on the clipboard, with the old way for pages that are not served over https.
 *
 * @param {string} text
 * @returns {Promise}
 */
const copy = (text) => {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    return new Promise((resolve, reject) => {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        if (ok) {
            resolve();
        } else {
            reject(new Error('copy'));
        }
    });
};

/**
 * Start.
 *
 * @param {string} uniqid
 */
export const init = (uniqid) => {
    const root = document.getElementById(uniqid);
    if (!root) {
        return;
    }
    const button = root.querySelector('[data-action="copyprompt"]');
    const status = root.querySelector('[data-region="status"]');
    button.addEventListener('click', async() => {
        const need = root.querySelector('[data-region="need"]').value.trim();
        const guide = root.querySelector('[data-region="guide"]').value;
        const heading = await getString('aihelper_heading', 'local_reportsdash');
        const later = await getString('aihelper_later', 'local_reportsdash');
        const prompt = `${guide.trim()}\n\n## ${heading}\n\n${need || later}\n`;
        try {
            await copy(prompt);
            status.textContent = await getString('aihelper_copied', 'local_reportsdash');
        } catch (e) {
            status.textContent = await getString('aihelper_copyfailed', 'local_reportsdash');
        }
    });
};
