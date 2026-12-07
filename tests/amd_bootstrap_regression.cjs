/* SPDX-License-Identifier: GPL-3.0-or-later */
// Real RequireJS loader; Moodle AJAX is a controlled fixture. No authentication or external model calls.
// Generate fixtures with browser_fixtures.php, then supply CUBEREADER_CHROMIUM and optionally CUBEREADER_REQUIREJS.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const data = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const root = path.resolve(__dirname, '..');
const loader = process.env.CUBEREADER_REQUIREJS || require.resolve('requirejs/require.js');
const results = [];
let browser, context;
async function setup(legacy = false, staleMarker = false) {
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setContent('<html><head>' + data.config_html + '</head><body><main id="region-main">'
        + '<div class="cr-activity"><div class="cr-story-content" data-cubereader-content="1"'
        + (staleMarker ? ' data-cubereader-mounted="1"' : '') + '>'
        + data.fixtures.english.html + '</div></div></main></body></html>');
    await page.addStyleTag({content: fs.readFileSync(path.join(root, 'styles.css'), 'utf8')});
    await page.evaluate(fixture => {
        window.M = {cfg: {wwwroot: 'https://moodle.invalid'}, str: {}};
        window.fixture = fixture;
        window.ajaxCalls = [];
    }, data.fixtures.english);
    await page.addScriptTag({content: fs.readFileSync(loader, 'utf8')});
    await page.evaluate(() => {
        require.config({enforceDefine: true, waitSeconds: 2});
        define('core/ajax', [], function() {
            return {call: requests => requests.map(async request => {
                window.ajaxCalls.push(request);
                if (request.methodname === 'local_cubereader_manifest') {
                    return {payload: JSON.stringify(window.fixture.manifest)};
                }
                const token = window.fixture.manifest.tokens[request.args.start];
                return {status: 'ready', requestid: request.args.requestid, payload: JSON.stringify({
                    surface: token.word, lemma: token.word, ipa: '/ʃaɪ/', translation_bg: 'срамежлив',
                    example_en: 'She is shy.', example_bg: 'Тя е срамежлива.', note_bg: '', reviewed: true, audio_url: ''
                })};
            })};
        });
    });
    if (legacy) {
        await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, 'fixtures/reader_020.min.js'), 'utf8')});
        const old = await initialise(page, 'local_cubereader/reader');
        assert.equal(old.resultType, 'undefined', 'Reproduce the exact return value in the user screenshot.');
        assert.equal(old.words, 0, 'The old module cannot find the new activity wrapper.');
    }
    await page.addScriptTag({content: fs.readFileSync(path.join(root, 'amd/build/reader_runtime_030.min.js'), 'utf8')});
    // Deliberately load the compatibility alias too: an already defined old name can remain stale.
    await page.addScriptTag({content: fs.readFileSync(path.join(root, 'amd/build/reader.min.js'), 'utf8')});
    return {page, errors};
}
async function initialise(page, name) {
    return page.evaluate(name => new Promise((resolve, reject) => {
        // RequireJS callbacks must be ordinary functions, not async functions.
        require([name], function(reader) {
            Promise.resolve(reader.init(17)).then(function(result) {
                resolve({result, resultType: typeof result, build: reader.build,
                    words: document.querySelectorAll('.cr-word').length});
            }, reject);
        }, reject);
    }), name);
}
async function verifyCard(page) {
    const shy = data.fixtures.english.manifest.tokens.find(token => token.word === 'shy').id;
    await page.locator('[data-cr-unit="' + shy + '"]').click();
    await page.waitForSelector('.cr-translation', {timeout: 2000});
    assert.equal(await page.locator('.cr-card-title').textContent(), 'shy');
    assert.equal(await page.locator('.cr-translation').textContent(), 'срамежлив');
}
(async() => {
    browser = await chromium.launch({headless: true, executablePath: process.env.CUBEREADER_CHROMIUM,
        args: ['--no-sandbox', '--single-process', '--no-zygote', '--disable-gpu']});
    context = await browser.newContext();
    for (const test of [
        {name: 'stale reader: undefined / 0 words; new runtime: true / 122 words', legacy: true},
        {name: 'stale mounted attribute without active words is repaired', legacy: true, staleMarker: true},
        {name: 'fresh compatibility alias uses the versioned runtime', module: 'local_cubereader/reader'},
        {name: 'direct runtime uses PHP configuration without M.str or core/str'}
    ]) {
        const {page, errors} = await setup(test.legacy, test.staleMarker);
        const result = await initialise(page, test.module || 'local_cubereader/reader_runtime_030');
        assert.equal(result.result, true); assert.equal(result.words, 122); assert.equal(result.build, '2026101602');
        assert.equal(await page.locator('.cr-toolbar').count(), 1);
        assert.equal(await page.evaluate(() => require.defined('core/str')), false);
        await verifyCard(page); assert.deepEqual(errors, []);
        results.push({name: test.name, status: 'PASS', result}); await page.close();
    }
    await browser.close(); console.log(JSON.stringify({loader: 'RequireJS', results}, null, 2));
})().catch(async error => { console.error(error); if (browser) { await browser.close(); } process.exitCode = 1; });
