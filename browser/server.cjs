'use strict';

const http = require('node:http');
const { chromium } = require('playwright');

const ORIGIN = 'https://tile.expert';
const SLUG = '[a-z0-9][a-z0-9-]{0,199}';
const ARTICLE_PATH = new RegExp(`^/it/tile/${SLUG}/${SLUG}/a/${SLUG}$`);
const MAX_HTML_BYTES = 5_000_000;
let busy = false;

function reply(response, status, body, contentType = 'text/plain; charset=utf-8') {
    response.writeHead(status, { 'Content-Type': contentType, 'Cache-Control': 'no-store' });
    response.end(body);
}

/** Fetch a public article with a fresh, standard browser context. */
async function fetchArticle(path, response) {
    let browser;
    try {
        browser = await chromium.launch({ headless: false, timeout: 10000 });
        const page = await browser.newPage();
        const upstream = await page.goto(ORIGIN + path, { waitUntil: 'domcontentloaded', timeout: 30000 });
        const status = upstream?.status();
        const finalUrl = new URL(page.url());
        if (finalUrl.origin !== ORIGIN || finalUrl.pathname !== path) {
            return reply(response, 502, 'Unexpected upstream URL');
        }
        if (status === 404) {
            return reply(response, 404, 'Article not found');
        }
        if (status !== 200 || upstream.headers()['cf-mitigated'] === 'challenge') {
            return reply(response, 502, 'Tile.Expert unavailable');
        }
        const store = page.locator('script[data-js-react-on-rails-store="appStore"]');
        await store.waitFor({ state: 'attached', timeout: 5000 });
        const html = await page.content();
        const loadedUrl = new URL(page.url());
        if (loadedUrl.origin !== ORIGIN || loadedUrl.pathname !== path) {
            return reply(response, 502, 'Unexpected upstream URL');
        }
        if (Buffer.byteLength(html, 'utf8') > MAX_HTML_BYTES) {
            return reply(response, 502, 'Upstream response too large');
        }
        return reply(response, 200, html, 'text/html; charset=utf-8');
    } catch (error) {
        console.error('Article fetch failed:', error.name);
        return reply(response, 502, 'Tile.Expert unavailable');
    } finally {
        try {
            await browser?.close();
        } catch (error) {
            console.error('Browser cleanup failed:', error.name);
        } finally {
            busy = false;
        }
    }
}

const server = http.createServer(async (request, response) => {
    const url = new URL(request.url, 'http://localhost');
    if (request.method !== 'GET') {
        return reply(response, 405, 'Method not allowed');
    }
    if (url.pathname === '/health') {
        return reply(response, 200, 'ok');
    }
    if (url.pathname !== '/html') {
        return reply(response, 404, 'Endpoint not found');
    }
    const path = url.searchParams.get('path');
    if (path === null || ARTICLE_PATH.exec(path)?.[0] !== path) {
        return reply(response, 400, 'Invalid article path');
    }
    if (busy) {
        return reply(response, 503, 'Browser busy');
    }
    busy = true;
    await fetchArticle(path, response);
});
server.listen(3000, '0.0.0.0');
