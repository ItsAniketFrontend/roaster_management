// Checks the JavaScript and CSS each page loads on first visit against the
// budgets in FRONTEND.md. Run after `npm run build`: `npm run size`.
//
// First load of a page = the app entry and everything it imports statically,
// plus the page's own chunk and its static imports, plus the lazy admin layout
// for admin pages, plus the global stylesheet
// and the font-face CSS (each file counted once). Font files themselves are
// not counted: they are cached and shared by every page.
// Sizes are gzip, as the browser downloads them.

import { readFileSync, existsSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const BUILD = 'public/build';
const ENTRY = 'resources/js/app.tsx';
// Loaded on every page by resources/views/app.blade.php (@vite and @fonts).
const STYLES = ['resources/css/app.css'];
const KB = 1024;

// Pages under resources/js/pages/app/ are the employee PWA; the rest are the admin app.
const budgets = {
    admin: { js: 250 * KB, css: 30 * KB },
    pwa: { js: 150 * KB, css: 20 * KB },
};

const manifestPath = `${BUILD}/manifest.json`;

if (!existsSync(manifestPath)) {
    console.error(`No ${manifestPath}. Run "npm run build" first.`);
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const sizes = new Map();

function gzipSize(file) {
    if (!sizes.has(file)) {
        sizes.set(file, gzipSync(readFileSync(`${BUILD}/${file}`)).length);
    }

    return sizes.get(file);
}

function collect(key, js, css) {
    const chunk = manifest[key];

    if (!chunk || js.has(chunk.file)) {
        return;
    }

    js.add(chunk.file);
    (chunk.css ?? []).forEach((file) => css.add(file));
    (chunk.imports ?? []).forEach((child) => collect(child, js, css));
}

const sum = (files) =>
    [...files].reduce((total, file) => total + gzipSize(file), 0);
const kb = (bytes) => `${(bytes / KB).toFixed(1)} KB`;

const pages = Object.keys(manifest)
    .filter((key) => key.startsWith('resources/js/pages/'))
    .sort();

if (
    !manifest[ENTRY] ||
    STYLES.some((key) => !manifest[key]) ||
    pages.length === 0
) {
    console.error(
        `The manifest is missing ${ENTRY}, ${STYLES.join(', ')} or the pages.`,
    );
    process.exit(1);
}

let failed = false;
const rows = [];

// The admin layouts are lazy chunks (resources/js/app.tsx) that a page outside
// /app and /auth loads on its first visit, so they count towards its budget.
function layoutsFor(page) {
    const name = page.replace('resources/js/pages/', '');

    if (name.startsWith('app/') || name.startsWith('auth/')) {
        return [];
    }

    return name.startsWith('settings/')
        ? [
              'resources/js/layouts/app-layout.tsx',
              'resources/js/layouts/settings/layout.tsx',
          ]
        : ['resources/js/layouts/app-layout.tsx'];
}

for (const page of pages) {
    const js = new Set();
    const css = new Set();
    collect(ENTRY, js, css);
    collect(page, js, css);
    layoutsFor(page).forEach((layout) => {
        if (!manifest[layout]) {
            console.error(`The manifest is missing ${layout}.`);
            process.exit(1);
        }

        collect(layout, js, css);
    });
    STYLES.forEach((key) => css.add(manifest[key].file));
    Object.keys(manifest)
        .filter((key) => key.startsWith('_fonts-') && key.endsWith('.css'))
        .forEach((key) => css.add(manifest[key].file));

    const kind = page.startsWith('resources/js/pages/app/') ? 'pwa' : 'admin';
    const budget = budgets[kind];
    const jsSize = sum(js);
    const cssSize = sum(css);
    const over = jsSize > budget.js || cssSize > budget.css;
    failed ||= over;

    rows.push({
        page: page.replace('resources/js/pages/', ''),
        kind,
        js: `${kb(jsSize)} / ${kb(budget.js)}`,
        css: `${kb(cssSize)} / ${kb(budget.css)}`,
        result: over ? 'OVER' : 'ok',
    });
}

console.table(rows);

if (failed) {
    console.error(
        'A page is over its first-load budget (FRONTEND.md, "Performance budgets").',
    );
    process.exit(1);
}

console.log(`All ${pages.length} pages are within their first-load budgets.`);
