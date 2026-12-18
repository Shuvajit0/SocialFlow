/**
 * Compares the landing and pricing pages with the design exports in
 * docs/design/*.zip, at the same viewport widths:
 *
 *   1. Side-by-side full-page screenshots (design left, ours right) in
 *      test-results/design-compare/, the 1360 and 390 px ones also copied to
 *      docs/screenshots/design-compare/.
 *   2. A computed-style diff of matched elements (font, size, line height,
 *      letter spacing, weight, colours, padding, radius, borders, gaps…).
 *      Text differs on purpose (our copy), so sizes that follow from text
 *      (width, height) are not compared.
 *
 *   npm run build && php artisan e2e:prepare --env=e2e
 *   node scripts/design-compare.mjs
 *
 * Exits 1 when a compared property differs.
 */
import { execFileSync, spawn } from 'node:child_process';
import {
    copyFileSync,
    createReadStream,
    existsSync,
    mkdirSync,
    rmSync,
    statSync,
    writeFileSync,
} from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { chromium } from '@playwright/test';

const ROOT = path.resolve(import.meta.dirname, '..');
const OUT = path.join(ROOT, 'test-results/design-compare');
const REF = path.join(OUT, 'reference');
const DOCS = path.join(ROOT, 'docs/screenshots/design-compare');
const APP_PORT = 8127;
const REF_PORT = 8128;
const WIDTHS = [1360, 1440, 1024, 768, 390];
const COMMITTED_WIDTHS = [1360, 390];

const PROPS = [
    'display',
    'fontFamily',
    'fontSize',
    'fontWeight',
    'lineHeight',
    'letterSpacing',
    'color',
    'backgroundColor',
    'paddingTop',
    'paddingRight',
    'paddingBottom',
    'paddingLeft',
    'marginTop',
    'marginBottom',
    'borderTopWidth',
    'borderTopStyle',
    'borderTopColor',
    'borderBottomWidth',
    'borderBottomColor',
    'borderTopLeftRadius',
    'rowGap',
    'columnGap',
    'maxWidth',
    'minHeight',
    'boxShadow',
    'textDecorationLine',
    'textUnderlineOffset',
    'outlineStyle',
    'textAlign',
    'verticalAlign',
    'flexGrow',
    'flexShrink',
    'flexBasis',
    'alignItems',
    'justifyContent',
    'flexWrap',
    'textWrap',
    'clipPath',
    'opacity',
];

/**
 * Matched elements: { label, design, ours } where each side is a CSS
 * selector, or { css } / { text } (the innermost element whose text is
 * `text`) followed by `up` parents and `next` siblings.
 */
const same = (label, side, from) => ({
    label,
    design: side,
    ours: side,
    from,
});

/** Mobile-only layouts we chose on purpose, and where they stop. */
const HEADER_FROM = 768; // one-line header with a menu below this
const TABLE_FROM = 1024; // narrow sticky label column below this
const FIGURES_FROM = 640; // two-column figure grid below this

const HOME = [
    same('header', 'header', HEADER_FROM),
    same('logo', 'header > a', HEADER_FROM),
    same('nav', 'header nav', HEADER_FROM),
    same('nav link', 'header nav a', HEADER_FROM),
    {
        label: 'nav call to action',
        design: 'header nav a:last-child',
        ours: '[data-testid=header-cta]',
        from: HEADER_FROM,
    },
    same('hero section', 'main > section:first-of-type'),
    same('hero row', 'main > section:first-of-type > div:first-child'),
    same('h1', 'h1'),
    same('hero side', 'main > section:first-of-type > div:first-child > div'),
    same('hero paragraph', 'main > section:first-of-type p'),
    same(
        'hero buttons',
        'main > section:first-of-type > div:first-child > div > div',
    ),
    {
        label: 'hero call to action',
        design: 'main > section:first-of-type a',
        ours: '[data-testid=hero-cta]',
    },
    same('hero second link', 'main > section:first-of-type a:nth-of-type(2)'),
    same('demo card', 'main > section:first-of-type > div:nth-of-type(2)'),
    same(
        'demo toolbar',
        'main > section:first-of-type > div:nth-of-type(2) > div:first-child',
    ),
    same('channel chips', '[role=group]'),
    same('chip, pressed', '[role=group] button:nth-of-type(1)'),
    same('chip', '[role=group] button:nth-of-type(2)'),
    {
        label: 'fill button',
        design: { text: 'Fill the empty slots' },
        ours: '[data-testid=demo-fill]',
    },
    same(
        'demo scroller',
        'main > section:first-of-type > div:nth-of-type(2) > div:nth-of-type(2)',
    ),
    same('day row', { text: 'Mon', up: 1 }),
    same('day', { text: 'Mon' }),
    same('slot', { text: 'New in: trailing pothos', up: 1 }),
    same('slot title', { text: 'New in: trailing pothos' }),
    same('slot meta', { text: 'New in: trailing pothos', next: 1 }),
    same('empty slot', { text: 'Empty, 8:30' }),
    same('status bar', 'p[aria-live]'),
    same('features section', 'main > section:nth-of-type(2)'),
    same('features inner', 'main > section:nth-of-type(2) > div'),
    same('features h2', 'main > section:nth-of-type(2) h2'),
    same('features paragraph', 'main > section:nth-of-type(2) h2 + p'),
    same('figure row', { css: 'figure', up: 1 }, FIGURES_FROM),
    same('figure', 'figure', FIGURES_FROM),
    same('figure image', 'figure svg', FIGURES_FROM),
    same('figure name', 'figure strong', FIGURES_FROM),
    same('figure note', 'figure figcaption > span', FIGURES_FROM),
    same('band', 'main > section:nth-of-type(3)'),
    same('band inner', 'main > section:nth-of-type(3) > div'),
    same('band h2', 'main > section:nth-of-type(3) h2'),
    same('band link', 'main > section:nth-of-type(3) a'),
    same(
        'statements',
        'main > section:nth-of-type(3) > div > div:nth-of-type(2)',
    ),
    same(
        'statement',
        'main > section:nth-of-type(3) > div > div:nth-of-type(2) > p',
    ),
    same('highlight', 'main > section:nth-of-type(3) p span'),
    same('approvals section', 'main > section:nth-of-type(4)'),
    same('approvals text', 'main > section:nth-of-type(4) > div:first-child'),
    same('approvals h2', 'main > section:nth-of-type(4) h2'),
    same('approvals paragraph', 'main > section:nth-of-type(4) h2 + p'),
    same('approval card', 'main > section:nth-of-type(4) > div:nth-of-type(2)'),
    same(
        'approval card head',
        'main > section:nth-of-type(4) > div:nth-of-type(2) > div:first-child',
    ),
    same('approval post', {
        text: 'Yellow leaves? Nine times out of ten, it’s the watering can. Here’s how to tell.',
    }),
    same('approval note', {
        text: 'Yellow leaves? Nine times out of ten, it’s the watering can. Here’s how to tell.',
        next: 1,
    }),
    same('approve button', { text: 'Approve post' }),
    {
        label: 'second button',
        design: { text: 'Send back' },
        ours: { text: 'Ask for changes' },
    },
    same('questions section', '#questions'),
    same('questions inner', '#questions > div'),
    same('questions h2', '#questions h2'),
    same('question, open', '#questions details'),
    same('question', '#questions details:nth-of-type(2)'),
    same('question, last', '#questions details:last-of-type'),
    same('question summary', '#questions summary'),
    same('answer, open', '#questions details p'),
    same('closing band', 'main > section:last-of-type'),
    same('closing inner', 'main > section:last-of-type > div'),
    same('closing h2', 'main > section:last-of-type h2'),
    same('closing button', 'main > section:last-of-type a'),
];

const FOOTER = [
    same('footer', 'footer'),
    same('footer inner', 'footer > div'),
    same('footer row', 'footer > div > div:first-child'),
    same('footer brand', 'footer > div > div:first-child > div'),
    same('footer logo', 'footer a'),
    same('footer tagline', 'footer p'),
    same('footer nav', 'footer nav'),
    same('footer column', 'footer nav > div'),
    same('footer heading', 'footer h3'),
    same('footer list', 'footer ul'),
    same('footer link', 'footer li a'),
    same('week strip', 'footer div[aria-hidden]'),
    same('week strip day', 'footer div[aria-hidden] > span'),
    same('week strip day 2', 'footer div[aria-hidden] > span:nth-child(2)'),
    same('footer bottom', 'footer > div > div:last-child'),
    same('footer bottom link', 'footer > div > div:last-child a'),
];

const PRICING = [
    same('header', 'header', HEADER_FROM),
    same('logo', 'header > a', HEADER_FROM),
    same('nav', 'header nav', HEADER_FROM),
    same('pricing section', 'main > section:first-of-type'),
    same('h1', 'h1'),
    same('intro', 'main > section:first-of-type > p'),
    same('table box', { css: 'table', up: 1 }),
    same('table', 'table', TABLE_FROM),
    same('head label', 'thead th:first-child', TABLE_FROM),
    same('plan head', 'thead th:nth-child(2)', TABLE_FROM),
    same('plan head stack', 'thead th:nth-child(2) > div', TABLE_FROM),
    same('plan name', 'thead th:nth-child(2) span:nth-child(1)', TABLE_FROM),
    same(
        'plan description',
        'thead th:nth-child(2) span:nth-child(2)',
        TABLE_FROM,
    ),
    same('plan price', 'thead th:nth-child(2) span:nth-child(3)', TABLE_FROM),
    same('plan period', 'thead th:nth-child(2) span:nth-child(4)', TABLE_FROM),
    same('plan button', 'thead th:nth-child(2) a', TABLE_FROM),
    {
        label: 'highlighted plan head',
        design: 'thead th:nth-child(3)',
        ours: 'thead th[class*=bg-yellow]',
        from: TABLE_FROM,
    },
    {
        label: 'highlighted plan button',
        design: 'thead th:nth-child(3) a',
        ours: 'thead th[class*=bg-yellow] a',
        from: TABLE_FROM,
    },
    same('row label', 'tbody th', TABLE_FROM),
    same('cell', 'tbody td', TABLE_FROM),
    {
        label: 'highlighted cell',
        design: 'tbody tr:first-child td:nth-of-type(2)',
        ours: 'tbody tr:first-child td[class*=bg-yellow]',
        from: TABLE_FROM,
    },
    same('last row label', 'tbody tr:last-child th', TABLE_FROM),
    same('included mark', 'tbody td svg', TABLE_FROM),
    same('not included', 'tbody td span', TABLE_FROM),
    same('start band', '#start'),
    same('start inner', '#start > div'),
    same('start h2', '#start h2'),
    same('start side', '#start > div > div'),
    same('email label', '#start label'),
    same('email row', '#start form > div'),
    same('email input', '#start input'),
    same('email button', '#start button'),
    same('email note', '#start form > p'),
];

const PAGES = [
    {
        name: 'home',
        design: 'home/Main.dc.html',
        ours: '/',
        elements: [...HOME, ...FOOTER],
    },
    {
        name: 'pricing',
        design: 'pricing/Pricing.dc.html',
        ours: '/pricing',
        elements: [...PRICING, ...FOOTER],
    },
];

// Element finder, run in the page.
const FIND = `(spec) => {
    const norm = (s) => s.replace(/\\s+/g, ' ').trim();
    let el = null;
    if (typeof spec.css === 'string') {
        el = document.querySelector(spec.css);
    } else {
        const matches = [...document.querySelectorAll('body *')].filter(
            (n) => norm(n.textContent || '') === spec.text,
        );
        el = matches.find((n) => !matches.some((m) => m !== n && n.contains(m))) || null;
        // The design export wraps every interpolated string in a
        // span.sc-interp; the element that carries the styles is its parent.
        while (el && el.classList.contains('sc-interp')) el = el.parentElement;
    }
    if (el && spec.closest) el = el.closest(spec.closest);
    for (let i = 0; el && i < (spec.up || 0); i++) el = el.parentElement;
    for (let i = 0; el && i < (spec.next || 0); i++) el = el.nextElementSibling;
    if (!el) return null;
    const cs = getComputedStyle(el);
    const out = {};
    for (const p of spec.props) out[p] = cs[p];
    return out;
}`;

/**
 * Values that render the same: a 0px border has no visible style or
 * colour; min-height auto and 0px only differ for flex items that would
 * shrink below their content, which none of these do.
 */
const normalise = (prop, value, all) => {
    if (value == null) {
        return value;
    }

    if (
        (prop === 'borderTopStyle' || prop === 'borderTopColor') &&
        all.borderTopWidth === '0px'
    ) {
        return '(no border)';
    }

    if (prop === 'borderBottomColor' && all.borderBottomWidth === '0px') {
        return '(no border)';
    }

    if (prop === 'verticalAlign' && !String(all.display).startsWith('inline')) {
        // vertical-align does nothing on block and flex boxes.
        return '(not inline)';
    }

    if (prop === 'boxShadow') {
        // Tailwind stacks empty ring and shadow layers in front of the
        // real one; they draw nothing.
        const layers = value
            .split(/,(?![^(]*\))/)
            .map((l) => l.trim())
            .filter(
                (l) => !/^rgba\(0, 0, 0, 0\) 0px 0px( 0px)?( 0px)?$/.test(l),
            );
        return layers.length ? layers.join(', ') : 'none';
    }

    if (prop === 'minHeight' && value === 'auto') {
        return '0px';
    }

    if (prop === 'fontFamily') {
        // Our self-hosted variable files carry a "Variable" family name.
        return value
            .split(',')[0]
            .replace(/["']/g, '')
            .replace(/ Variable$/, '')
            .trim();
    }

    return value;
};

function serveStatic(dir, port) {
    return http
        .createServer((req, res) => {
            const file = path.join(
                dir,
                decodeURIComponent(req.url.split('?')[0]),
            );

            if (
                !file.startsWith(dir) ||
                !existsSync(file) ||
                statSync(file).isDirectory()
            ) {
                res.writeHead(404);
                res.end();

                return;
            }

            const type =
                {
                    '.html': 'text/html',
                    '.js': 'text/javascript',
                    '.css': 'text/css',
                    '.woff2': 'font/woff2',
                }[path.extname(file)] ?? 'application/octet-stream';
            res.writeHead(200, { 'content-type': type });
            createReadStream(file).pipe(res);
        })
        .listen(port, '127.0.0.1');
}

async function waitFor(url) {
    for (let i = 0; i < 60; i++) {
        try {
            if ((await fetch(url)).ok) {
                return;
            }
        } catch {
            // not up yet
        }

        await new Promise((r) => setTimeout(r, 500));
    }

    throw new Error(`${url} did not start`);
}

async function open(browser, url, width) {
    const context = await browser.newContext({
        viewport: { width, height: 900 },
        deviceScaleFactor: 1,
        colorScheme: 'light',
        reducedMotion: 'reduce',
    });
    const page = await context.newPage();
    await page.addInitScript(() => {
        localStorage.setItem('cookie-notice-dismissed', '1');
        localStorage.setItem('appearance', 'light');
    });
    await page.goto(url, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(300);

    return { context, page };
}

/** Both screenshots side by side, scaled down, as one PNG. */
async function sideBySide(browser, left, right, file) {
    const page = await browser.newPage({
        viewport: { width: 400, height: 400 },
    });
    const img = (buf) => `data:image/png;base64,${buf.toString('base64')}`;
    await page.setContent(
        `<body style="margin:0;background:#ff00ff;display:flex;gap:10px;align-items:flex-start">` +
            `<img src="${img(left)}" style="width:${Math.round(left.width / 2)}px">` +
            `<img src="${img(right)}" style="width:${Math.round(right.width / 2)}px"></body>`,
    );
    await page.evaluate(() =>
        Promise.all([...document.images].map((i) => i.decode())),
    );
    await page.screenshot({ path: file, fullPage: true });
    await page.close();
}

const pngWidth = (buf) => buf.readUInt32BE(16);

rmSync(REF, { recursive: true, force: true });
mkdirSync(REF, { recursive: true });
execFileSync('unzip', [
    '-oq',
    path.join(ROOT, 'docs/design/Home-html.zip'),
    '-d',
    path.join(REF, 'home'),
]);
execFileSync('unzip', [
    '-oq',
    path.join(ROOT, 'docs/design/Pricing-html.zip'),
    '-d',
    path.join(REF, 'pricing'),
]);

const refServer = serveStatic(REF, REF_PORT);
const app = spawn(
    'php',
    ['artisan', 'serve', '--env=e2e', '--host=127.0.0.1', `--port=${APP_PORT}`],
    {
        stdio: 'ignore',
        cwd: ROOT,
        env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' },
    },
);

let failed = false;
const report = [];

try {
    await waitFor(`http://127.0.0.1:${APP_PORT}/robots.txt`);
    const browser = await chromium.launch(
        process.env.PW_CHROMIUM_PATH
            ? { executablePath: process.env.PW_CHROMIUM_PATH }
            : {},
    );
    mkdirSync(DOCS, { recursive: true });

    for (const target of PAGES) {
        for (const width of WIDTHS) {
            const design = await open(
                browser,
                `http://127.0.0.1:${REF_PORT}/${target.design}`,
                width,
            );
            const ours = await open(
                browser,
                `http://127.0.0.1:${APP_PORT}${target.ours}`,
                width,
            );

            for (const el of target.elements) {
                // Agreed mobile layouts (header menu, sticky plan labels,
                // figure grid) differ from the design below their
                // breakpoint; from it up they must match exactly.
                if (width < (el.from ?? 0)) {
                    continue;
                }

                const toSpec = (side) =>
                    typeof side === 'string'
                        ? { css: side, props: PROPS }
                        : { ...side, props: PROPS };
                const a = await design.page.evaluate(
                    `(${FIND})(${JSON.stringify(toSpec(el.design))})`,
                );
                const b = await ours.page.evaluate(
                    `(${FIND})(${JSON.stringify(toSpec(el.ours))})`,
                );

                if (!a || !b) {
                    failed = true;
                    report.push({
                        page: target.name,
                        width,
                        element: el.label,
                        property: '(element)',
                        design: a ? 'found' : 'missing',
                        ours: b ? 'found' : 'missing',
                    });
                    continue;
                }

                for (const prop of PROPS) {
                    const da = normalise(prop, a[prop], a);
                    const db = normalise(prop, b[prop], b);

                    if (da !== db) {
                        failed = true;
                        report.push({
                            page: target.name,
                            width,
                            element: el.label,
                            property: prop,
                            design: da,
                            ours: db,
                        });
                    }
                }
            }

            const left = await design.page.screenshot({ fullPage: true });
            const right = await ours.page.screenshot({ fullPage: true });
            Object.assign(left, { width: pngWidth(left) });
            Object.assign(right, { width: pngWidth(right) });
            const file = path.join(OUT, `${target.name}-${width}.png`);
            await sideBySide(browser, left, right, file);

            if (COMMITTED_WIDTHS.includes(width)) {
                copyFileSync(
                    file,
                    path.join(DOCS, `${target.name}-${width}.png`),
                );
            }

            await design.context.close();
            await ours.context.close();
        }
    }

    await browser.close();
} catch (e) {
    console.error(e instanceof Error ? e.stack : e);
    failed = true;
} finally {
    refServer.close();
    app.kill();
}

const lines = [
    '# Design comparison',
    '',
    `Pages: ${PAGES.map((p) => p.ours).join(', ')}. Widths: ${WIDTHS.join(', ')} px. ` +
        `Properties compared per element: ${PROPS.length}.`,
    '',
    'Agreed mobile layouts, compared from their breakpoint up: the header ' +
        `(one line with a menu below ${HEADER_FROM}px), the plan table ` +
        `(narrow sticky label column below ${TABLE_FROM}px) and the channel ` +
        `figures (two-column grid below ${FIGURES_FROM}px).`,
    '',
    report.length === 0
        ? 'No differences.'
        : [
              '| page | width | element | property | design | ours |',
              '|---|---|---|---|---|---|',
              ...report.map(
                  (r) =>
                      `| ${r.page} | ${r.width} | ${r.element} | ${r.property} | ${r.design} | ${r.ours} |`,
              ),
          ].join('\n'),
    '',
];
writeFileSync(path.join(OUT, 'report.md'), lines.join('\n'));
copyFileSync(path.join(OUT, 'report.md'), path.join(DOCS, 'report.md'));
console.log(lines.join('\n'));
process.exit(failed ? 1 : 0);
