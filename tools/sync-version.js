#!/usr/bin/env node
/**
 * Copy the version in version.json (the one place to change it) into every file that repeats it:
 * both plugins' version.php and the README badges.
 *
 *   node tools/sync-version.js           write the files
 *   node tools/sync-version.js --check   fail if any file is out of date (used by CI)
 *
 * To release: edit version.json, run this, add the CHANGELOG section, commit, then tag v<release>.
 */
'use strict';

const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const check = process.argv.includes('--check');
const v = JSON.parse(fs.readFileSync(path.join(root, 'version.json'), 'utf8'));

/** 401 -> "4.1", 503 -> "5.3". */
const moodle = (n) => `${Math.floor(n / 100)}.${n % 100}`;
const badge = (s) => encodeURIComponent(s).replace(/-/g, '--');

const supported = `[${v.supported.join(', ')}]`;
const php = (file, extra) => (text) => {
    let out = text
        .replace(/(\$plugin->version\s*=\s*)\d+;/, `$1${v.version};`)
        .replace(/(\$plugin->requires\s*=\s*)\d+;/, `$1${v.requires};`)
        .replace(/(\$plugin->supported\s*=\s*)\[[^\]]*\];/, `$1${supported};`)
        .replace(/(\$plugin->maturity\s*=\s*)\w+;/, `$1${v.maturity};`)
        .replace(/(\$plugin->release\s*=\s*)'[^']*';/, `$1'${v.release}';`);
    return extra ? extra(out) : out;
};

const moodlerange = `${moodle(v.supported[0])} – ${moodle(v.supported[1])}`;
const phprange = `${v.php[0]} – ${v.php[1]}`;

const files = {
    'local/reportsdash/version.php': php(),
    // The block needs the engine from the same release.
    'blocks/reportsdash/version.php': php('block', (t) =>
        t.replace(/('local_reportsdash'\s*=>\s*)\d+/, `$1${v.version}`)),
    'README.md': (t) => t
        .replace(/badge\/Moodle-[^"]*?-f98012" alt="[^"]*"/,
            `badge/Moodle-${badge(moodlerange)}-f98012" alt="Moodle ${moodlerange.replace(' – ', ' to ')}"`)
        .replace(/badge\/PHP-[^"]*?-777bb4" alt="[^"]*"/,
            `badge/PHP-${badge(phprange)}-777bb4" alt="PHP ${phprange.replace(' – ', ' to ')}"`)
        .replace(/Works on Moodle [\d.]+ LTS to [\d.]+ \(PHP [\d.]+ to [\d.]+;/,
            `Works on Moodle ${moodle(v.supported[0])} LTS to ${moodle(v.supported[1])} ` +
            `(PHP ${v.php[0]} to ${v.php[1]};`),
};

let stale = 0;
for (const [rel, update] of Object.entries(files)) {
    const file = path.join(root, rel);
    const before = fs.readFileSync(file, 'utf8');
    const after = update(before);
    if (after === before) {
        continue;
    }
    stale++;
    if (check) {
        console.error(`${rel} does not match version.json: run node tools/sync-version.js`);
    } else {
        fs.writeFileSync(file, after);
        console.log(`updated ${rel}`);
    }
}
if (check && stale) {
    process.exit(1);
}
console.log(check ? `version ${v.release} (${v.version}) is in sync` : `version ${v.release} (${v.version})`);
