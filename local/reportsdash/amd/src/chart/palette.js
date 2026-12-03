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
 * Chart colours. Eight categorical hues in a fixed, colour-blind-checked order (never cycled),
 * with separate steps for light and dark surfaces. Themes can override any slot with the CSS
 * variables --rd-series-1 ... --rd-series-8 on .local-reportsdash.
 *
 * @module     local_reportsdash/chart/palette
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const LIGHT = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
const DARK = ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'];

/** Colour for anything past slot 8 and for "Other": a neutral grey, so hues are never reused. */
const OVERFLOW = {light: '#9c9c9c', dark: '#6b6b6b'};

/**
 * Parse an rgb()/rgba() or hex colour into [r, g, b].
 *
 * @param {string} colour
 * @returns {number[]|null}
 */
const parse = (colour) => {
    const m = /rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/.exec(colour || '');
    if (m) {
        if (m[4] !== undefined && parseFloat(m[4]) === 0) {
            return null;
        }
        return [+m[1], +m[2], +m[3]];
    }
    const h = /^#([0-9a-f]{6})$/i.exec((colour || '').trim());
    return h ? [0, 2, 4].map((i) => parseInt(h[1].substr(i, 2), 16)) : null;
};

/**
 * Background colour actually behind an element (first non-transparent ancestor).
 *
 * @param {HTMLElement} el
 * @returns {number[]}
 */
const surfaceOf = (el) => {
    for (let node = el; node && node.nodeType === 1; node = node.parentElement) {
        const rgb = parse(getComputedStyle(node).backgroundColor);
        if (rgb) {
            return rgb;
        }
    }
    return [255, 255, 255];
};

/**
 * Theme tokens for charts drawn inside an element.
 *
 * @param {HTMLElement} el
 * @returns {{dark: boolean, surface: string, text: string, muted: string, grid: string, series: string[], overflow: string}}
 */
export const themeFor = (el) => {
    const [r, g, b] = surfaceOf(el);
    const dark = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255 < 0.45;
    const style = getComputedStyle(el);
    const base = dark ? DARK : LIGHT;
    const series = base.map((hex, i) => (style.getPropertyValue(`--rd-series-${i + 1}`) || '').trim() || hex);
    return {
        dark,
        surface: `rgb(${r}, ${g}, ${b})`,
        text: dark ? '#efefef' : '#191919',
        muted: dark ? '#9c9c9c' : '#666666',
        grid: dark ? 'rgba(255, 255, 255, 0.10)' : 'rgba(0, 0, 0, 0.08)',
        series,
        overflow: dark ? OVERFLOW.dark : OVERFLOW.light,
    };
};

/**
 * Colour for slot i (0-based).
 *
 * @param {object} theme From themeFor().
 * @param {number} i
 * @returns {string}
 */
export const slot = (theme, i) => (i < theme.series.length ? theme.series[i] : theme.overflow);
