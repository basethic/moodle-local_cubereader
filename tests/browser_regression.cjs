/* SPDX-License-Identifier: GPL-3.0-or-later */
// Usage: CUBEREADER_CHROMIUM=/path/to/chromium node tests/browser_regression.cjs fixtures.json [plugin-directory]
// Requires Playwright; all Moodle AJAX and core/str responses are controlled fixtures. No external service is contacted.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const data = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const plugin = path.resolve(process.argv[3] || path.join(__dirname, '..'));
const results = [];
let browser;
let context;
async function pageFor(fixture = 'explicit', options = {}) {
    const page = await context.newPage();
    await page.setViewportSize(options.mobile ? {width: 390, height: 844} : {width: 1280, height: 900});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let html = data.fixtures[fixture].html;
    if (fixture === 'nested') { html = '<div class="cube-reader">' + html + '</div>'; }
    if (options.activity) {
        html = '<div class="cr-activity"><h2>Activity heading</h2><div class="cr-story-content" data-cubereader-content="1">'
            + html + '</div></div>';
    } else { html = '<div class="generalbox">' + html + '</div>'; }
    await page.setContent('<main id="region-main">' + (data.config_html || '') + html + '</main>');
    if (options.prepare) {
        await page.locator('#region-main').evaluate(region => {
            region.insertAdjacentHTML('beforeend', '<button id="cr-prepare-start">Start</button>'
                + '<button id="cr-prepare-stop" disabled>Stop</button><progress id="cr-prepare-progress" value="0" max="1"></progress><p id="cr-prepare-status"></p>');
        });
    }
    await page.addStyleTag({content: fs.readFileSync(path.join(plugin, 'styles.css'), 'utf8')});
    await page.evaluate(({fixture, strings, options}) => {
        window.M = {cfg: {wwwroot: 'https://moodle.invalid'}, str: options.missingStrings ? {} : {local_cubereader: strings}};
        window.modules = {};
        window.calls = [];
        window.failManifest = Boolean(options.failManifest);
        window.pendingLookups = Number(options.pendingLookups || 0);
        window.failLookups = Boolean(options.failLookups);
        window.define = (name, dependencies, factory) => {
            if (typeof name !== 'string') { factory = dependencies; dependencies = name; name = window.loadingModule; }
            const services = {
                'core/str': {getStrings: async requests => requests.map(request => strings[request.key])},
                'core/ajax': {call: requests => requests.map(async request => {
                    window.calls.push(request);
                    await new Promise(resolve => setTimeout(resolve, 20));
                    if (request.methodname === 'local_cubereader_manifest') {
                        if (window.failManifest) { throw new Error('controlled manifest failure'); }
                        return {payload: JSON.stringify({...fixture.manifest, canmanage: !options.learner})};
                    }
                    const {start, end, requestid} = request.args;
                    if (window.failLookups) { throw new Error('controlled lookup failure'); }
                    if (window.pendingLookups-- > 0) { return {status: 'pending', requestid, payload: ''}; }
                    const first = fixture.manifest.tokens[start], last = fixture.manifest.tokens[end];
                    const surface = Array.from(fixture.manifest.text).slice(first.start, last.end).join('');
                    return {status: options.learner ? 'notprepared' : 'ready', requestid,
                        payload: JSON.stringify({surface, ipa: '/ʃaɪ/', translation_bg: 'срамежлив', example_en: 'She is shy.',
                            example_bg: 'Тя е срамежлива.', lemma: surface, note_bg: '', reviewed: !options.draft, audio_url: '',
                            edit_url: options.learner ? '' : 'https://moodle.invalid/local/cubereader/edit.php?id=7'})};
                })}
            };
            window.modules[name] = factory(...dependencies.map(dependency => services[dependency] || window.modules[dependency]));
        };
        window.testStrings = strings;
        window.playerStrings = Object.fromEntries(['play', 'pause', 'back', 'forward', 'seek', 'speed', 'mute', 'unmute', 'title', 'error']
            .map(key => [key, strings['player' + key]]));
    }, {fixture: data.fixtures[fixture], strings: data.strings, options});
    const modules = [...(fs.existsSync(path.join(plugin, 'amd/src/strings.js')) ? ['strings'] : []),
        ...(fs.existsSync(path.join(plugin, 'amd/src/reader_runtime_030.js')) ? ['reader_runtime_030'] : []),
        'reader', ...(options.player ? ['player'] : []), ...(options.prepare ? ['prepare_runtime_023', 'prepare'] : [])];
    for (const module of modules) {
        const file = path.join(plugin, 'amd', options.source ? 'src' : 'build', module + (options.source ? '.js' : '.min.js'));
        await page.evaluate(name => { window.loadingModule = name; }, 'local_cubereader/' + module);
        await page.addScriptTag({content: fs.readFileSync(file, 'utf8')});
    }
    return {page, errors};
}
async function mount(page, options = {}) {
    return page.evaluate(async options => {
        try {
            const reader = window.modules['local_cubereader/reader'];
            const start = () => reader.init(17, options.explicitStrings ? window.testStrings : undefined);
            const pending = [start()];
            if (options.duplicate) { pending.push(start()); }
            if (options.player) {
                pending.push(window.modules['local_cubereader/player'].init(options.explicitPlayerStrings ? window.playerStrings : undefined));
            }
            await Promise.all(pending);
            return '';
        } catch (error) { return error.message; }
    }, options);
}
async function visibleCard(page, index = 3) {
    await page.locator('.cr-word[data-cr-unit="' + index + '"]').click({timeout: 1500});
    await page.waitForFunction(() => document.querySelector('.cr-translation') || document.querySelector('.cr-popover:not([hidden]) .btn-secondary'), null, {timeout: 1500});
    assert.ok(await page.locator('.cr-popover').isVisible(), 'Selected word has a visible card.');
    assert.ok((await page.locator('.cr-card-title').textContent()).length, 'Card includes the selected word.');
}
async function scenario(name, run) {
    if (process.env.CUBEREADER_TEST_FILTER && !name.includes(process.env.CUBEREADER_TEST_FILTER)) { return; }
    try { await run(); results.push({name, status: 'PASS'}); }
    catch (error) { results.push({name, status: 'FAIL', reason: error.message.split('\n')[0]}); }
}
(async () => {
    browser = await chromium.launch({headless: true, executablePath: process.env.CUBEREADER_CHROMIUM,
        args: ['--no-sandbox', '--disable-dev-shm-usage', '--no-zygote', '--single-process', '--disable-gpu']});
    context = await browser.newContext();
    for (const source of [false, true]) {
        const build = source ? 'source' : 'packaged AMD';
        await scenario(build + ': existing story and explicit v0.1 strings', async () => {
            const {page, errors} = await pageFor('explicit', {source});
            assert.equal(await mount(page, {explicitStrings: true}), '');
            await visibleCard(page);
            assert.equal(await page.locator('.cr-translation').textContent(), 'срамежлив');
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': language component not preloaded', async () => {
            const {page, errors} = await pageFor('explicit', {source, missingStrings: true});
            assert.equal(await mount(page), '');
            await visibleCard(page); assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': player starts while Page manifest is loading', async () => {
            const {page, errors} = await pageFor('media', {source, player: true});
            assert.equal(await mount(page, {player: true}), '');
            await visibleCard(page); assert.equal(await page.locator('.cr-audio-player').count(), 1);
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': story copied inside new activity wrapper', async () => {
            const {page, errors} = await pageFor('nested', {source});
            assert.equal(await mount(page), '');
            await visibleCard(page); assert.equal(await page.locator('h2 .cr-word').count(), 0);
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': duplicate startup from activity and hook', async () => {
            const {page, errors} = await pageFor('explicit', {source});
            assert.equal(await mount(page, {duplicate: true}), '');
            assert.equal(await page.locator('.cr-word .cr-word').count(), 0);
            assert.equal(await page.locator('.cr-toolbar').count(), 1);
            await visibleCard(page); assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': visible startup failure and successful retry', async () => {
            const {page, errors} = await pageFor('explicit', {source, failManifest: true});
            assert.equal(await mount(page), '');
            assert.ok(await page.locator('.cr-start-error').isVisible());
            await page.evaluate(() => { window.failManifest = false; });
            await page.locator('.cr-start-error button').click();
            await visibleCard(page); assert.equal(await page.locator('.cr-start-error').count(), 0);
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': standalone activity content and player', async () => {
            const {page, errors} = await pageFor('media', {source, activity: true, player: true, missingStrings: true});
            assert.equal(await mount(page, {player: true}), '');
            await visibleCard(page); assert.equal(await page.locator('h2 .cr-word').count(), 0);
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': real text mismatch remains blocked and visible', async () => {
            const {page, errors} = await pageFor('explicit', {source});
            await page.locator('.cube-reader p').evaluate(node => { node.textContent = 'Different text.'; });
            assert.equal(await mount(page), '');
            assert.equal(await page.locator('.cr-word').count(), 0);
            assert.ok(await page.locator('.cr-start-error').isVisible());
            assert.deepEqual(errors, []); await page.close();
        });
        await scenario(build + ': dictionary preparation without preloaded labels', async () => {
            const {page, errors} = await pageFor('explicit', {source, prepare: true, missingStrings: true});
            await page.evaluate(async () => { await window.modules['local_cubereader/prepare'].init(17); });
            await page.locator('#cr-prepare-start').click();
            await page.waitForFunction(expected => document.getElementById('cr-prepare-status').textContent === expected,
                data.strings.prepared, {timeout: 2500});
            assert.equal(await page.evaluate(() => window.calls.filter(call => call.methodname === 'local_cubereader_lookup').length),
                data.fixtures.explicit.manifest.tokens.length);
            assert.equal(await page.locator('#cr-prepare-stop').isDisabled(), true);
            assert.deepEqual(errors, []); await page.close();
        });
    }
    await scenario('prepare: PHP configuration, progress, pending retry and duplicate init', async () => {
        const {page, errors} = await pageFor('explicit', {prepare: true, missingStrings: true, pendingLookups: 1});
        await page.evaluate(async () => {
            await window.modules['local_cubereader/prepare'].init(17);
            await window.modules['local_cubereader/prepare'].init(17);
        });
        assert.equal(await page.locator('#cr-prepare-status').textContent(), data.strings.prepareidle);
        await page.locator('#cr-prepare-start').click();
        await page.waitForFunction(expected => document.getElementById('cr-prepare-status').textContent === expected,
            data.strings.prepared, {timeout: 5000});
        assert.equal(await page.locator('#cr-prepare-progress').evaluate(p => p.value), data.fixtures.explicit.manifest.tokens.length);
        assert.equal(await page.evaluate(() => window.calls.filter(c => c.methodname === 'local_cubereader_manifest').length), 1);
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('prepare: stop after current card, then resume cached pass', async () => {
        const {page, errors} = await pageFor('explicit', {prepare: true, missingStrings: true});
        await page.evaluate(async () => { await window.modules['local_cubereader/prepare'].init(17); });
        await page.locator('#cr-prepare-start').click();
        await page.locator('#cr-prepare-stop').click();
        await page.waitForFunction(() => !document.getElementById('cr-prepare-start').disabled);
        assert.ok((await page.locator('#cr-prepare-status').textContent()).startsWith(data.strings.preparestopped));
        await page.locator('#cr-prepare-start').click();
        await page.waitForFunction(expected => document.getElementById('cr-prepare-status').textContent === expected, data.strings.prepared);
        assert.equal(await page.locator('#cr-prepare-progress').evaluate(p => p.value), data.fixtures.explicit.manifest.tokens.length);
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('prepare: visible lookup failure and successful retry', async () => {
        const {page, errors} = await pageFor('explicit', {prepare: true, failLookups: true});
        await page.evaluate(async () => { await window.modules['local_cubereader/prepare'].init(17); });
        await page.locator('#cr-prepare-start').click();
        await page.waitForSelector('#cr-prepare-status.cr-status-error');
        assert.ok((await page.locator('#cr-prepare-status').textContent()).includes('controlled lookup failure'));
        await page.evaluate(() => { window.failLookups = false; });
        await page.locator('#cr-prepare-start').click();
        await page.waitForFunction(expected => document.getElementById('cr-prepare-status').textContent === expected, data.strings.prepared);
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('card: direct teacher review link and fixed navigation clearance', async () => {
        const {page, errors} = await pageFor('english', {activity: true, draft: true});
        await page.locator('body').evaluate(body => body.insertAdjacentHTML('afterbegin', '<nav class="fixed-top" style="position:fixed;top:0;height:90px;width:100%;z-index:2000;background:white">Moodle navigation</nav>'));
        assert.equal(await mount(page), '');
        await visibleCard(page, 6);
        assert.ok((await page.locator('.cr-card-edit').getAttribute('href')).endsWith('edit.php?id=7'));
        if (process.env.CUBEREADER_SCREENSHOTS) { await page.screenshot({path: process.env.CUBEREADER_SCREENSHOTS + '/reader-desktop.png'}); }
        assert.ok(await page.locator('.cr-popover').evaluate(p => p.getBoundingClientRect().top >= 102));
        assert.ok(await page.locator('.cr-popover').evaluate(p => p.getBoundingClientRect().bottom <= innerHeight - 11));
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('mobile: Unicode, nested inline text, keyboard and viewport', async () => {
        const {page, errors} = await pageFor('unicode', {mobile: true});
        assert.equal(await mount(page), '');
        const word = page.locator('.cr-word[data-cr-unit="1"]');
        assert.equal(await word.textContent(), 'mistake');
        await word.focus(); await page.keyboard.press('Enter');
        await page.waitForSelector('.cr-translation');
        assert.equal(await page.locator('.cr-card-title').textContent(), 'mistake');
        if (process.env.CUBEREADER_SCREENSHOTS) { await page.screenshot({path: process.env.CUBEREADER_SCREENSHOTS + '/reader-mobile.png'}); }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.keyboard.press('Escape'); assert.equal(await page.locator('.cr-popover').isVisible(), false);
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('phrase: click on a word in a curated expression opens the full phrase', async () => {
        const {page, errors} = await pageFor('explicit');
        assert.equal(await mount(page), '');
        const phrase = page.locator('.cr-expression[data-cr-expression="a bit"]');
        assert.equal(await phrase.count(), 2);
        await phrase.first().click();
        await page.waitForSelector('.cr-translation');
        assert.equal(await page.locator('.cr-card-title').textContent(), 'a bit');
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('learner: unreviewed card still reports selected word without translation', async () => {
        const {page, errors} = await pageFor('explicit', {learner: true});
        assert.equal(await mount(page), ''); await visibleCard(page);
        assert.equal(await page.locator('.cr-card-title').textContent(), 'shy');
        assert.equal(await page.locator('.cr-translation').count(), 0);
        assert.equal(await page.locator('.cr-status').textContent(), data.strings.notprepared);
        assert.deepEqual(errors, []); await page.close();
    });
    await scenario('English: original demonstration and PHP configuration without M.str', async () => {
        const {page, errors} = await pageFor('english', {activity: true, missingStrings: true});
        assert.equal(await mount(page), '');
        assert.equal(await page.locator('.cr-word').count(), 122);
        const shy = data.fixtures.english.manifest.tokens.find(token => token.word === 'shy').id;
        await visibleCard(page, shy);
        assert.equal(await page.locator('[data-cubereader-build="2026101602"]').count(), 1);
        assert.deepEqual(errors, []); await page.close();
    });
    await browser.close();
    console.log(JSON.stringify({plugin, browser: 'Chromium', results}, null, 2));
    process.exitCode = results.some(result => result.status === 'FAIL') ? 1 : 0;
})().catch(async error => { console.error(error); if (browser) { await browser.close(); } process.exitCode = 1; });
