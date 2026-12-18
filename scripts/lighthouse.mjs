/**
 * Lighthouse for the public pages (/ and /pricing), mobile and desktop.
 * Fails (exit 1) when performance is under 90 or accessibility under 100.
 *
 *   npm run build && npm run lighthouse
 *
 * Starts `php artisan serve --env=e2e` (run `php artisan e2e:prepare
 * --env=e2e` once before) behind a small gzip proxy: `artisan serve` sends
 * text uncompressed, while production Nginx gzips it (deploy/nginx/compression.conf), and Lighthouse would
 * otherwise measure that difference rather than the page. Lighthouse runs
 * through `npx` (not a dependency: its own dependency tree carries npm
 * advisories) with Playwright's Chromium. Reports: test-results/lighthouse/.
 */
import { spawn } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import http from 'node:http';
import { gzipSync } from 'node:zlib';
import { chromium } from '@playwright/test';

const APP_PORT = 8125;
const PROXY_PORT = 8126;
const PAGES = ['/', '/pricing'];
const PRESETS = ['mobile', 'desktop'];
const MIN = { performance: 90, accessibility: 100 };
const OUT = 'test-results/lighthouse';

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// Async on purpose: the gzip proxy runs in this process and must keep serving.
const run = (cmd, args, env) =>
    new Promise((resolve) => {
        spawn(cmd, args, { stdio: 'inherit', env })
            .on('exit', (code) => resolve(code))
            .on('error', () => resolve(1));
    });

async function waitFor(url) {
    for (let i = 0; i < 60; i++) {
        try {
            const res = await fetch(url);

            if (res.ok) {
                return;
            }
        } catch {
            // not up yet
        }

        await sleep(500);
    }

    throw new Error(`${url} did not start`);
}

function gzipProxy() {
    return http.createServer((req, res) => {
        const upstream = http.request(
            {
                host: '127.0.0.1',
                port: APP_PORT,
                path: req.url,
                method: req.method,
                // Keep the Host header so asset URLs (and CSP self) stay on the proxy.
                headers: req.headers,
            },
            (up) => {
                const chunks = [];
                up.on('data', (c) => chunks.push(c));
                up.on('end', () => {
                    let body = Buffer.concat(chunks);
                    const headers = { ...up.headers };
                    const type = String(headers['content-type'] ?? '');

                    if (
                        /text|javascript|json|xml|svg|css/.test(type) &&
                        /gzip/.test(String(req.headers['accept-encoding']))
                    ) {
                        body = gzipSync(body);
                        headers['content-encoding'] = 'gzip';
                        delete headers['transfer-encoding'];
                        headers['content-length'] = String(body.length);
                    }

                    res.writeHead(up.statusCode ?? 502, headers);
                    res.end(body);
                });
            },
        );
        upstream.on('error', () => {
            res.writeHead(502);
            res.end();
        });
        req.pipe(upstream);
    });
}

const app = spawn(
    'php',
    ['artisan', 'serve', '--env=e2e', '--host=127.0.0.1', `--port=${APP_PORT}`],
    { stdio: 'ignore', env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' } },
);
const proxy = gzipProxy().listen(PROXY_PORT, '127.0.0.1');
let failed = false;

try {
    await waitFor(`http://127.0.0.1:${PROXY_PORT}/robots.txt`);
    console.log(`Server up on http://127.0.0.1:${PROXY_PORT} (gzip proxy).`);
    mkdirSync(OUT, { recursive: true });
    const chrome = process.env.PW_CHROMIUM_PATH || chromium.executablePath();
    const rows = [];

    for (const page of PAGES) {
        for (const preset of PRESETS) {
            const name = `${page === '/' ? 'home' : page.slice(1)}-${preset}`;
            console.log(`Lighthouse ${page} (${preset})...`);
            const status = await run(
                'npx',
                [
                    '--yes',
                    'lighthouse@12',
                    `http://127.0.0.1:${PROXY_PORT}${page}`,
                    ...(preset === 'desktop' ? ['--preset=desktop'] : []),
                    '--only-categories=performance,accessibility,best-practices,seo',
                    '--chrome-flags=--headless=new --no-sandbox',
                    '--output=json',
                    '--output=html',
                    `--output-path=${OUT}/${name}`,
                    '--quiet',
                ],
                { ...process.env, CHROME_PATH: chrome },
            );

            if (status !== 0) {
                throw new Error(`Lighthouse failed for ${page} (${preset})`);
            }

            const report = JSON.parse(
                readFileSync(`${OUT}/${name}.report.json`, 'utf8'),
            );
            const score = (key) =>
                Math.round((report.categories[key]?.score ?? 0) * 100);
            const row = {
                page,
                preset,
                performance: score('performance'),
                accessibility: score('accessibility'),
                'best-practices': score('best-practices'),
                seo: score('seo'),
                LCP: report.audits['largest-contentful-paint'].displayValue,
            };
            rows.push(row);

            for (const [key, min] of Object.entries(MIN)) {
                if (row[key] < min) {
                    failed = true;
                }
            }
        }
    }

    console.table(rows);
    console.log(
        failed
            ? `FAIL: performance must be >= ${MIN.performance} and accessibility ${MIN.accessibility}.`
            : `OK: performance >= ${MIN.performance}, accessibility ${MIN.accessibility}. Reports in ${OUT}/.`,
    );
} catch (e) {
    console.error(e instanceof Error ? e.message : e);
    failed = true;
} finally {
    proxy.close();
    app.kill();
}

process.exit(failed ? 1 : 0);
