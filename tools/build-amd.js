// Builds amd/build/*.min.js without a Moodle checkout (same output shape as Moodle's grunt).
// Setup once: cd tools && npm install. Run: node tools/build-amd.js local/reportsdash local_reportsdash
// Usage: node build.js <plugin dir> <component>
const babel = require('@babel/core'); const {minify} = require('terser');
const fs = require('fs'); const path = require('path');
const [dir, component] = process.argv.slice(2);
const src = path.join(dir, 'amd', 'src');
const files = [];
(function walk(d) { for (const f of fs.readdirSync(d)) { const p = path.join(d, f);
  if (fs.statSync(p).isDirectory()) { if (f !== 'vendor') walk(p); } else if (f.endsWith('.js')) files.push(p); } })(src);
(async () => { for (const file of files) {
  const rel = path.relative(src, file).split(path.sep).join('/').replace(/\.js$/, '');
  const out = babel.transformFileSync(file, {babelrc: false, configFile: false,
    presets: [['@babel/preset-env', {targets: '> 0.25%, last 2 versions, not dead', modules: false}]],
    plugins: ['@babel/plugin-transform-modules-amd'], sourceMaps: false});
  const named = out.code.replace('define(',`define("${component}/${rel}", `);
  const min = await minify(named, {compress: true, mangle: true, format: {comments: false}});
  const dest = path.join(dir, 'amd', 'build', rel + '.min.js');
  fs.mkdirSync(path.dirname(dest), {recursive: true}); fs.writeFileSync(dest, min.code);
  console.log('built', `${component}/${rel}`, min.code.length, 'bytes');
}})().catch((e) => { console.error(e.message); process.exit(1); });
