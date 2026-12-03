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
 * A minimal PDF writer: one JPEG image (the dashboard snapshot) laid over A4 landscape pages,
 * split at the given break lines so widgets are not cut in half where possible.
 *
 * @module     local_reportsdash/pdf
 * @copyright  2026 Jowin John Chemban (https://github.com/jowinjohnchemban)
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** A4 landscape, in points. */
export const PAGE = {width: 842, height: 595, margin: 24};

/**
 * Where to split an image of the given height into pages.
 *
 * @param {number} total Image height (px).
 * @param {number} pageHeight Image pixels that fit on one page.
 * @param {number[]} breaks Lines (px from the top) where a split does not cut through content.
 * @returns {Array<[number, number]>} [top, bottom] of each page.
 */
export const paginate = (total, pageHeight, breaks = []) => {
    const pages = [];
    const sorted = breaks.filter((b) => b > 0 && b < total).sort((a, b) => a - b);
    let top = 0;
    while (top < total - 0.5) {
        const limit = top + pageHeight;
        if (limit >= total) {
            pages.push([top, total]);
            break;
        }
        // The lowest clean break on this page, if it keeps at least a third of a page.
        const from = top + pageHeight / 3;
        const fits = sorted.filter((b) => b > from && b <= limit);
        const bottom = fits.length ? fits[fits.length - 1] : limit;
        pages.push([top, bottom]);
        top = bottom;
    }
    return pages;
};

/**
 * Number formatting for PDF operators.
 *
 * @param {number} n
 * @returns {string}
 */
const num = (n) => (Math.round(n * 1000) / 1000).toString();

/**
 * Text to Latin-1 bytes (PDF syntax is ASCII; titles are written as UTF-16 hex strings).
 *
 * @param {string} s
 * @returns {Uint8Array}
 */
const ascii = (s) => {
    const out = new Uint8Array(s.length);
    for (let i = 0; i < s.length; i++) {
        out[i] = s.charCodeAt(i) % 256;
    }
    return out;
};

/**
 * A PDF text string in UTF-16BE hex, safe for any characters.
 *
 * @param {string} s
 * @returns {string}
 */
const pdfString = (s) => {
    let hex = 'FEFF';
    for (let i = 0; i < s.length; i++) {
        hex += s.charCodeAt(i).toString(16).padStart(4, '0').toUpperCase();
    }
    return `<${hex}>`;
};

/**
 * Build a PDF.
 *
 * @param {object} image {bytes: Uint8Array (JPEG), width: number, height: number} in pixels.
 * @param {number[]} breaks Clean break lines in image pixels.
 * @param {string} title Document title.
 * @returns {Uint8Array}
 */
export const buildPdf = (image, breaks = [], title = '') => {
    const contentWidth = PAGE.width - 2 * PAGE.margin;
    const contentHeight = PAGE.height - 2 * PAGE.margin;
    const scale = contentWidth / image.width;
    const pages = paginate(image.height, contentHeight / scale, breaks);

    // Object numbers: 1 catalog, 2 pages, 3 info, 4 image, then a page and a content stream per page.
    const objects = [];
    const pageIds = pages.map((_, i) => 5 + i * 2);
    objects[1] = ascii('<< /Type /Catalog /Pages 2 0 R >>');
    objects[2] = ascii(`<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pages.length} >>`);
    objects[3] = ascii(`<< /Title ${pdfString(title)} /Producer (local_reportsdash) >>`);
    objects[4] = [
        ascii(`<< /Type /XObject /Subtype /Image /Width ${image.width} /Height ${image.height} /ColorSpace /DeviceRGB ` +
            `/BitsPerComponent 8 /Filter /DCTDecode /Length ${image.bytes.length} >>\nstream\n`),
        image.bytes,
        ascii('\nendstream'),
    ];
    pages.forEach(([top, bottom], i) => {
        const sliceHeight = (bottom - top) * scale;
        const w = image.width * scale;
        const h = image.height * scale;
        const x = PAGE.margin;
        const y = PAGE.height - PAGE.margin - h + top * scale;
        const clipY = PAGE.height - PAGE.margin - sliceHeight;
        const stream = `q ${num(PAGE.margin)} ${num(clipY)} ${num(contentWidth)} ${num(sliceHeight)} re W n ` +
            `${num(w)} 0 0 ${num(h)} ${num(x)} ${num(y)} cm /Im0 Do Q`;
        objects[pageIds[i]] = ascii(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${PAGE.width} ${PAGE.height}] ` +
            `/Resources << /XObject << /Im0 4 0 R >> >> /Contents ${pageIds[i] + 1} 0 R >>`);
        objects[pageIds[i] + 1] = ascii(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
    });

    const parts = [ascii('%PDF-1.4\n%\xe2\xe3\xcf\xd3\n')];
    let offset = parts[0].length;
    const offsets = [];
    for (let id = 1; id < objects.length; id++) {
        offsets[id] = offset;
        const body = Array.isArray(objects[id]) ? objects[id] : [objects[id]];
        const chunk = [ascii(`${id} 0 obj\n`), ...body, ascii('\nendobj\n')];
        for (const c of chunk) {
            parts.push(c);
            offset += c.length;
        }
    }
    const count = objects.length;
    let xref = `xref\n0 ${count}\n0000000000 65535 f \n`;
    for (let id = 1; id < count; id++) {
        xref += `${String(offsets[id]).padStart(10, '0')} 00000 n \n`;
    }
    xref += `trailer\n<< /Size ${count} /Root 1 0 R /Info 3 0 R >>\nstartxref\n${offset}\n%%EOF\n`;
    parts.push(ascii(xref));

    const total = parts.reduce((n, p) => n + p.length, 0);
    const out = new Uint8Array(total);
    let pos = 0;
    parts.forEach((p) => {
        out.set(p, pos);
        pos += p.length;
    });
    return out;
};
