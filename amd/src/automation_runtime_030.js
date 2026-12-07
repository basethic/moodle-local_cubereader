/* SPDX-License-Identifier: GPL-3.0-or-later */
define(['core/ajax'], function(Ajax) {
    'use strict';
    const mounted = new Set();
    const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
    const init = async cmid => {
        if (document.readyState === 'loading') {
            await new Promise(resolve => document.addEventListener('DOMContentLoaded', resolve, {once: true}));
        }
        const start = document.getElementById('cr-auto-start');
        const stop = document.getElementById('cr-auto-stop');
        const status = document.getElementById('cr-auto-status');
        const progress = document.getElementById('cr-auto-progress');
        const publish = document.getElementById('cr-auto-publish');
        const download = document.getElementById('cr-auto-download');
        if (!start || !stop || !status || !progress || !download || mounted.has(cmid)) { return; }
        let strings;
        try {
            const config = JSON.parse(document.getElementById('cr-config-' + cmid).textContent);
            if (Number(config.cmid) !== Number(cmid) || !config.strings.autodone) { throw new Error('Configuration'); }
            strings = config.strings;
        } catch (error) { status.textContent = 'CubeReader: please reload this page.'; start.disabled = true; return; }
        mounted.add(cmid);
        const call = (methodname, args) => Ajax.call([{methodname, args}])[0];
        let running = false, cancelled = false, frame;
        stop.addEventListener('click', () => { cancelled = true; stop.disabled = true; });
        // Returning to an interrupted page keeps the saved server cards; a fresh plan skips them.
        start.addEventListener('click', async() => {
            if (running) { return; }
            running = true; cancelled = false; start.disabled = true; stop.disabled = false;
            if (publish) { publish.disabled = true; }
            download.hidden = true; status.classList.remove('cr-status-error');
            try {
                status.textContent = strings.loading;
                const automated = !publish || publish.checked;
                const plan = JSON.parse((await call('local_cubereader_preparation', {cmid, action: 'plan', sourcehash: '', automated})).payload);
                const manifest = plan.manifest;
                progress.max = plan.total; progress.value = plan.prepared;
                for (const index of plan.missing) {
                    if (cancelled) { break; }
                    status.textContent = strings.autopreparing + ' ' + (progress.value + 1) + ' / ' + plan.total + ' · ' + manifest.tokens[index].word;
                    let result;
                    for (let retry = 0; retry < 6; retry++) {
                        result = await call('local_cubereader_lookup', {cmid, sourcehash: manifest.sourcehash, start: index, end: index, requestid: index});
                        if (result.status !== 'pending' || cancelled || retry === 5) { break; }
                        await delay(Math.min(2500, 750 + retry * 350));
                    }
                    if (result.status !== 'ready') {
                        if (cancelled) { break; }
                        throw new Error(result.status === 'pending' ? strings.pending : strings.notprepared);
                    }
                    progress.value++;
                }
                for (const phrase of (plan.missingphrases || [])) {
                    if (cancelled) { break; }
                    status.textContent = strings.autopreparing + ' ' + (progress.value + 1) + ' / ' + plan.total + ' · ' + phrase.surface;
                    let result;
                    for (let retry = 0; retry < 6; retry++) {
                        result = await call('local_cubereader_lookup', {cmid, sourcehash: manifest.sourcehash,
                            start: phrase.start, end: phrase.end, requestid: phrase.start});
                        if (result.status !== 'pending' || cancelled || retry === 5) { break; }
                        await delay(Math.min(2500, 750 + retry * 350));
                    }
                    if (result.status !== 'ready') {
                        if (cancelled) { break; }
                        throw new Error(result.status === 'pending' ? strings.pending : strings.notprepared);
                    }
                    progress.value++;
                }
                if (cancelled) { status.textContent = strings.preparestopped + ' ' + progress.value + ' / ' + plan.total; return; }
                status.textContent = strings.autodownloading;
                const done = JSON.parse((await call('local_cubereader_preparation', {cmid, action: 'finish', sourcehash: manifest.sourcehash, automated})).payload);
                if (cancelled) { status.textContent = strings.preparestopped; return; }
                download.href = done.downloadurl; download.hidden = false;
                if (frame) { frame.remove(); }
                frame = document.createElement('iframe'); frame.hidden = true; frame.title = strings.autodownloading;
                frame.src = done.downloadurl; document.body.append(frame);
                status.textContent = strings.autodone;
                document.dispatchEvent(new CustomEvent('cubereader:package-ready', {detail: {cmid, url: done.downloadurl}}));
            } catch (error) {
                status.textContent = strings.lookupfailed + ' ' + (error.message || '');
                status.classList.add('cr-status-error');
            } finally {
                start.textContent = strings.autoresume; start.disabled = false; stop.disabled = true; running = false;
                if (publish) { publish.disabled = false; }
            }
        });
    };
    return {init};
});
