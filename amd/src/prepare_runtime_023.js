/* SPDX-License-Identifier: GPL-3.0-or-later */
define(['core/ajax'], function(Ajax) {
    'use strict';
    const active = new Set();
    const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
    const init = async(cmid, strings) => {
        if (document.readyState === 'loading') {
            await new Promise(resolve => document.addEventListener('DOMContentLoaded', resolve, {once: true}));
        }
        const start = document.getElementById('cr-prepare-start');
        const stop = document.getElementById('cr-prepare-stop');
        const status = document.getElementById('cr-prepare-status');
        const progress = document.getElementById('cr-prepare-progress');
        if (!start || !stop || !status || active.has(cmid)) { return; }
        try {
            const config = document.getElementById('cr-config-' + cmid);
            const data = config && JSON.parse(config.textContent);
            strings = strings || (data && Number(data.cmid) === Number(cmid) && data.strings)
                || (typeof M !== 'undefined' && M.str && M.str.local_cubereader);
            if (!strings || !strings.preparing) { throw new Error('Missing page configuration'); }
        } catch (error) {
            status.textContent = 'CubeReader: ' + (strings && strings.preparestartfailed || 'Please reload this page.');
            start.disabled = true;
            return;
        }
        active.add(cmid);
        status.textContent = strings.prepareidle;
        let cancelled = false;
        let running = false;
        const call = (methodname, args) => Ajax.call([{methodname, args}])[0];
        stop.addEventListener('click', () => { cancelled = true; stop.disabled = true; });
        start.addEventListener('click', async() => {
            if (running) { return; }
            running = true; start.disabled = true; stop.disabled = false; cancelled = false;
            let completed = 0;
            try {
                status.textContent = strings.loading;
                const manifest = JSON.parse((await call('local_cubereader_manifest', {cmid})).payload);
                if (!manifest.canmanage) { throw new Error(strings.notprepared); }
                if (progress) { progress.max = manifest.tokens.length; progress.value = 0; }
                for (let i = 0; i < manifest.tokens.length && !cancelled; i++) {
                    status.textContent = strings.preparing + ' ' + (i + 1) + ' / ' + manifest.tokens.length + ' · ' + manifest.tokens[i].word;
                    let result;
                    for (let retry = 0; retry < 4; retry++) {
                        result = await call('local_cubereader_lookup', {cmid, sourcehash: manifest.sourcehash, start: i, end: i, requestid: i});
                        if (result.status !== 'pending' || cancelled || retry === 3) { break; }
                        await delay(750 + retry * 350);
                    }
                    if (result.status !== 'ready') {
                        if (cancelled) { break; }
                        throw new Error(result.status === 'pending' ? strings.pending : strings.notprepared);
                    }
                    completed++;
                    if (progress) { progress.value = completed; }
                }
                status.textContent = cancelled ? strings.preparestopped + ' ' + completed + ' / ' + manifest.tokens.length : strings.prepared;
                status.classList.remove('cr-status-error');
            } catch (error) {
                status.textContent = strings.lookupfailed + ' ' + (error.message || '');
                status.classList.add('cr-status-error');
            } finally {
                start.textContent = strings.prepareresume;
                start.disabled = false; stop.disabled = true; running = false;
            }
        });
    };
    return {init};
});
