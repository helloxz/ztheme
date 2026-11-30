/**
 * 生成 Font Awesome 子集。
 *
 * 用到的图标从主题模板/JS 中自动扫描，正文里额外使用的图标写在 CONTENT_ICONS 里。
 * 输出：
 *   static/fontawesome/webfonts/subset/*.woff2
 *   static/fontawesome/css/subset.css
 *
 * 新增图标后重新执行：npm run icons
 */
import fs from 'node:fs';
import path from 'node:path';
import subsetFont from 'subset-font';

const root = path.resolve(import.meta.dirname, '..');
const faDir = path.join(root, 'static', 'fontawesome');
const sourceCss = path.join(faDir, 'css', 'all.min.css');
const outCss = path.join(faDir, 'css', 'subset.css');
const outFontDir = path.join(faDir, 'webfonts', 'subset');

// 正文中额外使用的图标（模板里没有，全站文章扫描得到）
const CONTENT_ICONS = {
  solid: ['server', 'image', 'windows', 'map-marker'],
  regular: [],
  brands: [],
};

const FONT_FILES = {
  solid: 'fa-solid-900.woff2',
  regular: 'fa-regular-400.woff2',
  brands: 'fa-brands-400.woff2',
};

// 1. 扫描主题模板与 JS 中用到的图标
const used = { solid: new Set(), regular: new Set(), brands: new Set() };
const skipDirs = new Set(['node_modules', '.git', 'dist', 'fontawesome']);

function walk(dir) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (skipDirs.has(entry.name)) continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      walk(full);
    } else if (/\.(php|js)$/.test(entry.name)) {
      const code = fs.readFileSync(full, 'utf8');
      for (const m of code.matchAll(/fa-(solid|regular|brands)\s+fa-([a-z0-9-]+)/g)) {
        used[m[1]].add(m[2]);
      }
    }
  }
}
walk(root);
for (const [style, names] of Object.entries(CONTENT_ICONS)) {
  for (const name of names) used[style].add(name);
}

// 2. 从原始 CSS 中提取图标类对应的码点和规则
const css = fs.readFileSync(sourceCss, 'utf8');
const iconMap = new Map();
for (const m of css.matchAll(/([^{}]+)\{content:"\\([0-9a-f]{2,5})"\}/g)) {
  const selector = m[1].trim();
  const codepoint = parseInt(m[2], 16);
  for (const cls of selector.match(/\.fa-[a-z0-9-]+/g) || []) {
    iconMap.set(cls.slice(4), { codepoint, rule: `${selector}{content:"\\${m[2]}"}` });
  }
}

// 3. 收集每个字体需要的码点与规则
const codepoints = { solid: new Set(), regular: new Set(), brands: new Set() };
const rules = new Set();
const missing = [];

for (const style of Object.keys(used)) {
  for (const name of used[style]) {
    const icon = iconMap.get(name);
    if (!icon) {
      missing.push(`${style}:${name}`);
      continue;
    }
    codepoints[style].add(icon.codepoint);
    rules.add(icon.rule);
  }
}
if (missing.length) {
  console.warn('⚠ 以下图标在 Font Awesome 6.5.1 中不存在，已跳过：', missing.join(', '));
}

// 4. 子集化字体
fs.mkdirSync(outFontDir, { recursive: true });
const sizes = {};
for (const style of Object.keys(FONT_FILES)) {
  const cps = codepoints[style];
  if (!cps.size) continue;
  const text = [...cps].sort((a, b) => a - b).map((cp) => String.fromCodePoint(cp)).join('');
  const source = fs.readFileSync(path.join(faDir, 'webfonts', FONT_FILES[style]));
  const subset = await subsetFont(source, text, { targetFormat: 'woff2' });
  const outFile = path.join(outFontDir, FONT_FILES[style]);
  fs.writeFileSync(outFile, subset);
  sizes[style] = { glyphs: cps.size, bytes: subset.length };
}

// 5. 生成精简 CSS
const fontFaces = [];
if (codepoints.brands.size) {
  fontFaces.push(
    '@font-face{font-family:"Font Awesome 6 Brands";font-style:normal;font-weight:400;font-display:swap;' +
      'src:url(../webfonts/subset/fa-brands-400.woff2) format("woff2")}'
  );
}
if (codepoints.regular.size) {
  fontFaces.push(
    '@font-face{font-family:"Font Awesome 6 Free";font-style:normal;font-weight:400;font-display:swap;' +
      'src:url(../webfonts/subset/fa-regular-400.woff2) format("woff2")}'
  );
}
if (codepoints.solid.size) {
  fontFaces.push(
    '@font-face{font-family:"Font Awesome 6 Free";font-style:normal;font-weight:900;font-display:swap;' +
      'src:url(../webfonts/subset/fa-solid-900.woff2) format("woff2")}'
  );
}

const base = [
  '.fa{font-family:var(--fa-style-family,"Font Awesome 6 Free");font-weight:var(--fa-style,900)}',
  '.fa,.fa-brands,.fa-classic,.fa-regular,.fa-sharp,.fa-solid,.fab,.far,.fas{-moz-osx-font-smoothing:grayscale;-webkit-font-smoothing:antialiased;display:var(--fa-display,inline-block);font-style:normal;font-variant:normal;line-height:1;text-rendering:auto}',
  '.fa-classic,.fa-regular,.fa-solid,.far,.fas{font-family:"Font Awesome 6 Free"}',
  '.fa-solid,.fas{font-weight:900}',
  '.fa-regular,.far{font-weight:400}',
  '.fa-brands,.fab{font-family:"Font Awesome 6 Brands";font-weight:400}',
  '.fa-fw{text-align:center;width:1.25em}',
  '.fa-flip-horizontal{-webkit-transform:scaleX(-1);transform:scaleX(-1)}',
];

const header = `/*! Font Awesome Free 6.5.1 子集（自动生成，请勿手改）\n * 重新生成：npm run icons\n * 新增模板图标或正文图标后必须重新执行，否则新图标不会显示。\n */\n`;

fs.writeFileSync(outCss, header + fontFaces.join('\n') + '\n' + base.join('\n') + '\n' + [...rules].join('\n') + '\n');

console.log('图标子集完成：');
for (const [style, info] of Object.entries(sizes)) {
  console.log(`  ${style}: ${info.glyphs} 个字形, ${(info.bytes / 1024).toFixed(1)} KB`);
}
console.log(`  CSS: ${(fs.statSync(outCss).size / 1024).toFixed(1)} KB`);
