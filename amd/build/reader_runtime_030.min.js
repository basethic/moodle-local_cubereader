/* SPDX-License-Identifier: GPL-3.0-or-later */
define(['core/ajax'], function(Ajax) {
    'use strict';
    const BUILD = '2026101602';
    const skip = new Set(['SCRIPT', 'STYLE', 'AUDIO', 'VIDEO', 'IFRAME', 'OBJECT', 'SVG', 'BUTTON', 'SELECT', 'TEXTAREA', 'A']);
    const blocks = new Set(['P', 'DIV', 'SECTION', 'ARTICLE', 'LI', 'UL', 'OL', 'H1', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'TABLE', 'TR', 'TD', 'BR']);
    const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
    const call = (methodname, args) => Ajax.call([{methodname, args}])[0];
    const initialisations = new Map();
    const pageStrings = async(cmid, supplied) => {
        if (document.readyState === 'loading') {
            await new Promise(resolve => document.addEventListener('DOMContentLoaded', resolve, {once: true}));
        }
        if (supplied) { return supplied; }
        const config = document.getElementById('cr-config-' + cmid);
        if (config) {
            const data = JSON.parse(config.textContent);
            if (Number(data.cmid) === Number(cmid) && data.strings && typeof data.strings.readerhint === 'string') {
                return data.strings;
            }
        }
        // Compatibility for a previously installed activity view during the two-plugin upgrade.
        if (typeof M !== 'undefined' && M.str && M.str.local_cubereader) { return M.str.local_cubereader; }
        throw new Error('CubeReader page configuration is missing.');
    };
    const element = (tag, cls, text) => {
        const node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    };
    // Offsets are Unicode code points, with explicit mapping back to UTF-16 DOM offsets.
    const collect = root => {
        const raw = [];
        const walk = node => {
            if (node.nodeType === Node.TEXT_NODE) {
                let offset = 0;
                for (const char of node.nodeValue) {
                    raw.push({char, node, offset, length: char.length});
                    offset += char.length;
                }
                return;
            }
            if (node.nodeType !== Node.ELEMENT_NODE) { return; }
            if (skip.has(node.tagName) || node.hidden || node.getAttribute('aria-hidden') === 'true'
                    || node.classList.contains('cube-reader-ignore')) { return; }
            if (blocks.has(node.tagName)) { raw.push({char: ' '}); }
            Array.from(node.childNodes).forEach(walk);
            if (blocks.has(node.tagName)) { raw.push({char: ' '}); }
        };
        walk(root);
        const chars = [];
        const points = [];
        let space = false;
        raw.forEach(point => {
            let char = point.char.replace(/[\u2018\u2019]/g, "'").replace(/\u00a0/g, ' ');
            if (/\s/u.test(char)) { space = chars.length > 0; return; }
            if (space) { chars.push(' '); points.push(null); space = false; }
            chars.push(char); points.push(point);
        });
        return {text: chars.join(''), points};
    };
    const startupError = (cmid, strings, key = 'readerstartfailed') => {
        const region = document.getElementById('region-main');
        if (!region) { return; }
        region.querySelectorAll('.cr-start-error').forEach(notice => notice.remove());
        const notice = element('div', 'cr-start-error cube-reader-ignore alert alert-warning');
        notice.setAttribute('role', 'status');
        notice.append(element('p', '', strings && strings[key] || 'CubeReader could not start. Please try again.'));
        const retry = element('button', 'btn btn-sm btn-secondary', strings && strings.retry || 'Try again');
        retry.type = 'button';
        retry.addEventListener('click', () => { notice.remove(); init(cmid); });
        notice.append(retry); region.prepend(notice);
    };
    const mount = async(cmid, strings) => {
        const previous = document.querySelector('[data-cubereader-mounted]');
        if (previous && previous.querySelector('.cr-word')) { return true; }
        // A stale reader may have marked the container without ever creating active words.
        if (previous) { previous.removeAttribute('data-cubereader-mounted'); }
        let manifest;
        try {
            strings = await pageStrings(cmid, strings);
            manifest = JSON.parse((await call('local_cubereader_manifest', {cmid})).payload);
        } catch (error) {
            startupError(cmid, strings);
            return false;
        }
        // Select the exact server-owned text, including an explicit root copied into an activity wrapper.
        const candidates = [
            ...Array.from(document.querySelectorAll('#region-main .cube-reader')).reverse(),
            ...document.querySelectorAll('#region-main [data-cubereader-content]'),
            ...document.querySelectorAll('#region-main .generalbox')
        ];
        let root, mapping;
        for (const candidate of candidates) {
            const collected = collect(candidate);
            if (collected.text === manifest.text) { root = candidate; mapping = collected; break; }
        }
        if (!root) { startupError(cmid, strings, 'dommismatch'); return false; }
        document.querySelectorAll('#region-main .cr-start-error').forEach(notice => notice.remove());
        root.dataset.cubereaderMounted = '1';
        root.dataset.cubereaderBuild = BUILD;
        root.dataset.cubereaderCmid = String(cmid);
        root.classList.add('cr-reader');
        const words = [];
        for (const token of [...manifest.tokens].reverse()) {
            const start = mapping.points[token.start];
            const end = mapping.points[token.end - 1];
            if (!start || !end) { continue; }
            const range = document.createRange();
            range.setStart(start.node, start.offset);
            range.setEnd(end.node, end.offset + end.length);
            const span = element('span', 'cr-word');
            span.dataset.crUnit = String(token.id);
            span.setAttribute('role', 'button');
            span.setAttribute('aria-haspopup', 'dialog');
            span.setAttribute('aria-label', token.word);
            span.tabIndex = -1;
            span.append(range.extractContents());
            range.insertNode(span);
            words[token.id] = span;
        }
        if (words[0]) { words[0].tabIndex = 0; }
        // Phrases come ONLY from the server manifest (same source as TTS preparation).
        const phraseMap = new Map();
        (Array.isArray(manifest.expressions) ? manifest.expressions : []).forEach(expression => {
            if (!Number.isInteger(expression.start) || !Number.isInteger(expression.end)
                    || expression.start < 0 || expression.end >= words.length || expression.end <= expression.start) { return; }
            for (let pos = expression.start; pos <= expression.end; pos++) {
                phraseMap.set(pos, {start: expression.start, end: expression.end});
                if (words[pos]) {
                    words[pos].classList.add('cr-expression');
                    words[pos].dataset.crExpression = expression.surface;
                    words[pos].setAttribute('aria-label', expression.surface);
                }
            }
        });
        const toolbar = element('div', 'cr-toolbar');
        toolbar.append(element('span', 'cr-language', 'EN → BG · ' + manifest.cefr));
        toolbar.append(element('p', 'cr-hint', strings.readerhint));
        if (manifest.canmanage) {
            const manage = element('a', 'cr-manage', strings.manage);
            manage.href = M.cfg.wwwroot + '/local/cubereader/manage.php?id=' + cmid;
            toolbar.append(manage);
        }
        root.before(toolbar);
        root.setAttribute('aria-label', strings.wordnavigation);
        const dialog = element('aside', 'cr-popover');
        dialog.hidden = true;
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'false');
        dialog.setAttribute('aria-labelledby', 'cr-card-title-' + cmid);
        const close = element('button', 'cr-close', '×');
        close.type = 'button'; close.setAttribute('aria-label', strings.close);
        const content = element('div', 'cr-card-content');
        content.setAttribute('aria-live', 'polite');
        dialog.append(close, content);
        document.body.append(dialog);
        let sequence = 0;
        let active = null;
        let queued = null;
        let running = false;
        let currentAudio = null;
        document.addEventListener('cubereader:storyplay', () => { if (currentAudio) { currentAudio.pause(); } });
        let pausedStory = null;
        let favourites = [];
        const matchingFavourite = surface => favourites.find(word => normaliseAnswer(word) === normaliseAnswer(surface));
        const syncFavourites = () => call('local_cubereader_favourites', {cmid, action: 'list', surface: ''})
            .then(result => { favourites = JSON.parse(result.payload); drawFavourites(); }).catch(() => {});
        const saved = element('button', 'cr-saved-toggle', '☆ ' + (strings.savedwords || 'Трудни думи'));
        saved.type = 'button';
        const savedPanel = element('section', 'cr-saved-panel'); savedPanel.hidden = true;
        savedPanel.setAttribute('aria-label', strings.savedwords || 'Трудни думи');
        toolbar.insertBefore(saved, manifest.canmanage ? toolbar.querySelector('.cr-manage') : null);
        toolbar.after(savedPanel);
        saved.setAttribute('aria-expanded', 'false');
        saved.addEventListener('click', () => {
            savedPanel.hidden = !savedPanel.hidden;
            saved.setAttribute('aria-expanded', String(!savedPanel.hidden));
            drawFavourites();
        });
        function drawFavourites() {
            saved.textContent = '☆ ' + (strings.savedwords || 'Трудни думи') + (favourites.length ? ' (' + favourites.length + ')' : '');
            savedPanel.replaceChildren();
            if (savedPanel.hidden) { return; }
            const head = element('div', 'cr-saved-head');
            const heading = element('strong', '', strings.savedwords || 'Трудни думи');
            const actions = element('div', 'cr-saved-actions');
            if (favourites.length) {
                const all = element('button', 'cr-saved-start', '↻ ' + (strings.practicestart || 'Преговаряй всички'));
                all.type = 'button';
                all.addEventListener('click', () => startPractice(favourites[0], all));
                actions.append(all);
            }
            const shut = element('button', 'cr-saved-close', '×'); shut.type = 'button';
            shut.setAttribute('aria-label', strings.close); shut.addEventListener('click', () => {
                savedPanel.hidden = true; saved.setAttribute('aria-expanded', 'false'); saved.focus();
            });
            actions.append(shut); head.append(heading, actions); savedPanel.append(head);
            if (!favourites.length) { savedPanel.append(element('p', 'cr-saved-empty', strings.nosavedwords || 'Все още нямаш отбелязани думи.')); return; }
            savedPanel.append(element('p', 'cr-saved-help', strings.practicehelp || 'Натисни дума, за да я упражниш.'));
            const list = element('ul', 'cr-saved-list');
            favourites.forEach(surface => {
                const li = element('li');
                const item = element('button', 'cr-saved-word', surface);
                item.type = 'button'; item.dataset.savedSurface = surface;
                item.setAttribute('aria-label', (strings.practiceword || 'Упражни') + ': ' + surface);
                item.addEventListener('click', () => startPractice(surface, item));
                const remove = element('button', 'cr-saved-remove', '×'); remove.type = 'button';
                remove.setAttribute('aria-label', (strings.removefavourite || 'Премахни') + ': ' + surface);
                remove.addEventListener('click', () => updateFavourite(surface, 'remove'));
                li.append(item, remove); list.append(li);
            }); savedPanel.append(list);
        }
        const updateFavourite = (surface, action) => call('local_cubereader_favourites', {cmid, action, surface})
            .then(result => { favourites = JSON.parse(result.payload); drawFavourites();
                const pin = content.querySelector('.cr-pin');
                if (pin && active && normaliseAnswer(active.surface) === normaliseAnswer(surface)) { pin.textContent = matchingFavourite(surface)
                    ? '★ ' + (strings.saved || 'Отбелязана') : '☆ ' + (strings.saveword || 'Отбележи за учене');
                    pin.setAttribute('aria-pressed', String(Boolean(matchingFavourite(surface)))); }
                return true;
            }).catch(() => {
                const note = element('p', 'cr-status', strings.lookupfailed); content.append(note);
                return false;
            });
        syncFavourites();
        const position = () => {
            if (!active) { return; }
            if (window.innerWidth < 641) { dialog.style.maxHeight = ''; return; }
            const rect = active.anchor.getBoundingClientRect();
            const width = Math.min(390, window.innerWidth - 24);
            dialog.style.width = width + 'px';
            dialog.style.left = Math.max(12, Math.min(window.innerWidth - width - 12, rect.left)) + 'px';
            const header = document.querySelector('nav.fixed-top, .navbar.fixed-top, #page-header.fixed-top');
            const safeTop = header ? Math.max(12, header.getBoundingClientRect().bottom + 12) : 12;
            dialog.style.maxHeight = Math.max(140, window.innerHeight - safeTop - 12) + 'px';
            const height = dialog.getBoundingClientRect().height;
            let top = rect.bottom + 10;
            if (top + height > window.innerHeight - 12) { top = rect.top - height - 10; }
            top = Math.max(safeTop, Math.min(window.innerHeight - height - 12, top));
            dialog.style.top = top + 'px';
        };
        const closeDialog = (focus = true) => {
            const anchor = active && active.anchor;
            sequence++; active = null; queued = null;
            dialog.hidden = true;
            words.forEach(word => word && word.classList.remove('cr-active'));
            if (words[0]) { words[0].tabIndex = 0; }
            if (currentAudio) { currentAudio.pause(); }
            if (pausedStory) {
                const audio = pausedStory; pausedStory = null;
                if (audio.isConnected && audio.paused && !audio.ended) { audio.play().catch(() => {}); }
            }
            if (focus) { (anchor && anchor.isConnected ? anchor : saved).focus(); }
        };
        close.addEventListener('click', () => closeDialog());
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !dialog.hidden) { event.preventDefault(); closeDialog(); }
        });
        document.addEventListener('pointerdown', event => {
            if (!dialog.hidden && !dialog.contains(event.target) && !root.contains(event.target)) {
                closeDialog(false);
            }
        });
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, {passive: true});
        const title = surface => {
            const heading = element('h3', 'cr-card-title', surface);
            heading.id = 'cr-card-title-' + cmid;
            return heading;
        };
        const status = message => {
            content.replaceChildren(title(active ? active.practice ? strings.practiceheading : active.surface : ''),
                element('p', 'cr-status', message));
            position();
        };
        const normaliseAnswer = text => String(text || '').normalize('NFKC').toLocaleLowerCase('en')
            .replace(/[\u2018\u2019]/g, "'").trim().replace(/\s+/gu, ' ').replace(/[.!?]+$/u, '').trim();
        const maskSurface = (sentence, surface) => {
            if (!sentence || !surface) { return ''; }
            const escaped = surface.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');
            const pattern = new RegExp('(^|[^\\p{L}\\p{N}])(' + escaped + ')(?=$|[^\\p{L}\\p{N}])', 'giu');
            if (!pattern.test(sentence)) { return ''; }
            const blanks = surface.trim().split(/\s+/u).map(() => '______').join(' ');
            return sentence.replace(pattern, (match, prefix) => prefix + blanks);
        };
        const soundIcon = () => {
            const ns = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(ns, 'svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('aria-hidden', 'true');
            svg.setAttribute('focusable', 'false');
            const body = document.createElementNS(ns, 'path');
            body.setAttribute('d', 'M11 5 6 9H3v6h3l5 4V5Z');
            const waves = document.createElementNS(ns, 'path');
            waves.setAttribute('d', 'M15.5 8.5a5 5 0 0 1 0 7m3-10a9 9 0 0 1 0 13');
            svg.append(body, waves);
            return svg;
        };
        const listenButton = card => {
            const listen = element('button', 'cr-listen btn btn-primary btn-sm');
            listen.type = 'button'; listen.disabled = !card.audio_url;
            const speaker = element('span', 'cr-speaker-icon');
            speaker.append(soundIcon());
            listen.append(speaker, document.createTextNode(' ' + strings.listen));
            listen.addEventListener('click', async() => {
                if (currentAudio) { currentAudio.pause(); }
                document.querySelectorAll('audio').forEach(audio => audio.pause());
                currentAudio = new Audio(card.audio_url);
                try { await currentAudio.play(); }
                catch (error) { content.append(element('p', 'cr-status', strings.audioplayfailed)); }
            });
            return listen;
        };
        const render = card => {
            content.replaceChildren(title(card.surface), element('p', 'cr-ipa', card.ipa));
            content.append(element('p', 'cr-translation', card.translation_bg));
            const example = element('div', 'cr-example-block');
            example.append(element('p', 'cr-label', strings.example),
                element('p', 'cr-example', card.example_en), element('p', 'cr-example-bg', card.example_bg));
            content.append(example);
            if (card.note_bg) { content.append(element('p', 'cr-note', card.note_bg)); }
            if (card.lemma && card.lemma.toLowerCase() !== card.surface.toLowerCase()) {
                content.append(element('p', 'cr-lemma', strings.lemma + ': ' + card.lemma));
            }
            const pin = element('button', 'cr-pin', (matchingFavourite(active.surface) ? '★ ' + (strings.saved || 'Отбелязана')
                : '☆ ' + (strings.saveword || 'Отбележи за учене')));
            pin.type = 'button'; pin.setAttribute('aria-pressed', String(Boolean(matchingFavourite(active.surface))));
            pin.addEventListener('click', () => {
                const matched = matchingFavourite(active.surface);
                updateFavourite(matched || active.surface, matched ? 'remove' : 'add');
            });
            content.append(pin);
            content.append(listenButton(card));
            if (!card.audio_url) { content.append(element('p', 'cr-audio-note', strings.audionotready)); }
            if (manifest.canmanage && card.edit_url) {
                const edit = element('a', 'cr-card-edit', strings.reviewcard); edit.href = card.edit_url; content.append(edit);
            }
            position();
        };
        /** Active recall: learners see the meaning and a gap, not the target word. */
        const renderPractice = card => {
            const expected = active.surface;
            const original = active.savedSurface;
            const progress = favourites.indexOf(original);
            const study = element('div', 'cr-practice');
            content.replaceChildren(title(strings.practiceheading || 'Спомни си думата'));
            if (progress >= 0) {
                content.append(element('p', 'cr-practice-count',
                    (strings.practiceposition || 'Дума') + ' ' + (progress + 1) + ' / ' + favourites.length));
            }
            const meaning = element('div', 'cr-practice-meaning');
            meaning.append(element('p', 'cr-label', strings.practicemeaning || 'ЗНАЧЕНИЕ'),
                element('p', 'cr-translation', card.translation_bg));
            study.append(meaning);
            const example = maskSurface(card.example_en, expected)
                || maskSurface(manifest.sentences[manifest.tokens[active.start].sentence], expected);
            if (example) {
                const context = element('div', 'cr-practice-context');
                context.append(element('p', 'cr-label', strings.practiceexample || 'ДОВЪРШИ ИЗРЕЧЕНИЕТО'),
                    element('p', 'cr-practice-gap', example));
                if (card.example_bg && maskSurface(card.example_en, expected)) {
                    context.append(element('p', 'cr-example-bg', card.example_bg));
                }
                study.append(context);
            }
            const form = element('form', 'cr-practice-form');
            const label = element('label', 'cr-practice-label', strings.practiceinput || 'Напиши на английски');
            const input = element('input', 'cr-practice-input');
            input.type = 'text'; input.maxLength = 100; input.autocomplete = 'off';
            input.spellcheck = false; input.lang = 'en';
            input.setAttribute('autocapitalize', 'off');
            const inputId = 'cr-practice-' + cmid;
            input.id = inputId; label.setAttribute('for', inputId);
            const controls = element('div', 'cr-practice-controls');
            const check = element('button', 'cr-practice-check btn btn-primary', strings.practicecheck || 'Провери');
            check.type = 'submit';
            const hint = element('button', 'cr-practice-hint', strings.practicehint || 'Подсказка');
            hint.type = 'button';
            const reveal = element('button', 'cr-practice-reveal', strings.practicereveal || 'Покажи отговора');
            reveal.type = 'button';
            controls.append(check, hint, reveal);
            const clue = element('p', 'cr-practice-clue'); clue.hidden = true;
            const feedback = element('p', 'cr-practice-feedback');
            feedback.setAttribute('role', 'status'); feedback.setAttribute('aria-live', 'polite');
            form.append(label, input, controls, clue, feedback);
            study.append(form);
            const solution = element('div', 'cr-practice-solution'); solution.hidden = true;
            const answer = element('p', 'cr-practice-answer', card.surface);
            solution.append(answer, element('p', 'cr-ipa', card.ipa));
            if (card.example_en) {
                const illustration = element('div', 'cr-example-block');
                illustration.append(element('p', 'cr-label', strings.example),
                    element('p', 'cr-example', card.example_en));
                if (card.example_bg) { illustration.append(element('p', 'cr-example-bg', card.example_bg)); }
                solution.append(illustration);
            }
            if (card.note_bg) { solution.append(element('p', 'cr-note', card.note_bg)); }
            solution.append(listenButton(card));
            if (!card.audio_url) { solution.append(element('p', 'cr-audio-note', strings.audionotready)); }
            const choices = element('div', 'cr-practice-finish');
            const again = element('button', 'cr-practice-again', strings.practiceagain || 'Опитай пак');
            again.type = 'button';
            const next = element('button', 'cr-practice-next', strings.practicenext || 'Следваща дума');
            next.type = 'button'; next.hidden = favourites.length < 2;
            const mastered = element('button', 'cr-practice-mastered', '✓ ' + (strings.practicemastered || 'Вече я знам'));
            mastered.type = 'button'; mastered.hidden = true;
            choices.append(again, next, mastered);
            solution.append(choices); study.append(solution); content.append(study);

            let attempts = 0;
            const showClue = () => {
                clue.hidden = false;
                clue.textContent = (strings.practicehinttext || 'Първи букви:') + ' ' +
                    expected.trim().split(/\s+/u).map(part => Array.from(part)[0] + '…').join(' ');
            };
            const showSolution = correct => {
                controls.hidden = true; input.disabled = true;
                solution.hidden = false; mastered.hidden = !correct;
                feedback.className = 'cr-practice-feedback ' + (correct ? 'cr-practice-correct' : 'cr-practice-revealed');
                feedback.textContent = correct ? strings.practicecorrect : strings.practicesolution;
                position();
                again.focus();
            };
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!input.value.trim()) { input.focus(); return; }
                const correct = normaliseAnswer(input.value) === normaliseAnswer(expected);
                if (correct) { showSolution(true); return; }
                attempts++;
                input.setAttribute('aria-invalid', 'true');
                if (attempts >= 2) { showClue(); showSolution(false); return; }
                feedback.className = 'cr-practice-feedback cr-practice-try';
                feedback.textContent = strings.practicetry || 'Опитай отново или използвай подсказката.';
                showClue(); input.select();
            });
            hint.addEventListener('click', showClue);
            reveal.addEventListener('click', () => showSolution(false));
            again.addEventListener('click', () => {
                attempts = 0; input.value = ''; input.disabled = false;
                input.removeAttribute('aria-invalid');
                controls.hidden = false; solution.hidden = true; clue.hidden = true;
                feedback.textContent = ''; feedback.className = 'cr-practice-feedback';
                input.focus(); position();
            });
            next.addEventListener('click', () => {
                const current = favourites.indexOf(original);
                const nextWord = favourites[(current + 1) % favourites.length];
                const button = Array.from(savedPanel.querySelectorAll('.cr-saved-word'))
                    .find(item => item.dataset.savedSurface === nextWord);
                if (nextWord) { startPractice(nextWord, button || saved); }
            });
            mastered.addEventListener('click', async() => {
                mastered.disabled = true;
                if (await updateFavourite(original, 'remove')) {
                    closeDialog(false);
                    saved.focus();
                } else { mastered.disabled = false; }
            });
            position(); input.focus();
        };
        const work = async() => {
            if (running) { return; }
            running = true;
            while (queued) {
                const task = queued; queued = null;
                try {
                    let result;
                    for (let retry = 0; retry < 4; retry++) {
                        result = await call('local_cubereader_lookup', {cmid, sourcehash: manifest.sourcehash,
                            start: task.start, end: task.end, requestid: task.sequence});
                        if (result.status !== 'pending' || !active || active.sequence !== task.sequence) { break; }
                        await delay(750 + retry * 350);
                    }
                    if (!active || active.sequence !== task.sequence || result.requestid !== task.sequence) { continue; }
                    if (result.status === 'ready') {
                        const card = JSON.parse(result.payload);
                        if (active.practice) { renderPractice(card); } else { render(card); }
                    } else {
                        status(result.status === 'pending' ? strings.pending : strings.notprepared);
                        const retryButton = element('button', 'btn btn-sm btn-secondary', strings.retry);
                        retryButton.type = 'button';
                        retryButton.addEventListener('click', () => { if (active) { queued = {...active}; work(); } });
                        content.append(retryButton); position();
                    }
                } catch (error) {
                    if (active && active.sequence === task.sequence) {
                        status(strings.lookupfailed + (error.message ? ' ' + error.message : ''));
                    }
                }
            }
            running = false;
        };
        const open = (start, end, keyboard = false, practiceSurface = null, focusAnchor = null) => {
            if (currentAudio) { currentAudio.pause(); }
            if (dialog.hidden) {
                const story = Array.from(document.querySelectorAll('#region-main audio')).find(audio => !audio.paused && !audio.ended);
                if (story) { pausedStory = story; story.pause(); }
            }
            sequence++;
            words.forEach(word => { if (word) { word.classList.remove('cr-active'); word.tabIndex = -1; } });
            for (let i = start; i <= end; i++) { if (words[i]) { words[i].classList.add('cr-active'); } }
            const anchor = focusAnchor || words[start];
            if (words[start]) { words[start].tabIndex = 0; }
            const first = manifest.tokens[start], last = manifest.tokens[end];
            active = {start, end, anchor, sequence, surface: Array.from(manifest.text).slice(first.start, last.end).join(''),
                practice: practiceSurface !== null, savedSurface: practiceSurface};
            queued = {...active}; dialog.hidden = false;
            status(strings.loading);
            if (keyboard) { close.focus(); }
            work();
        };
        // Resolve a saved surface only against real token boundaries in this Story.
        // This also supports saved items from earlier 0.4.0 installations.
        const findSavedRange = surface => {
            const expected = normaliseAnswer(surface);
            const chars = Array.from(manifest.text);
            for (let i = 0; i < manifest.tokens.length; i++) {
                const first = manifest.tokens[i];
                for (let j = i; j < Math.min(manifest.tokens.length, i + 8); j++) {
                    const last = manifest.tokens[j];
                    if (first.sentence !== last.sentence) { break; }
                    const candidate = chars.slice(first.start, last.end).join('');
                    if (normaliseAnswer(candidate) === expected) { return {start: i, end: j}; }
                    if (candidate.length > surface.length + 6) { break; }
                }
            }
            return null;
        };
        function startPractice(surface, focusAnchor) {
            const target = findSavedRange(surface);
            if (!target) {
                savedPanel.querySelectorAll('.cr-saved-warning').forEach(warning => warning.remove());
                savedPanel.append(element('p', 'cr-saved-warning', strings.practicemissing
                    || 'Тази дума вече не е в текста. Можеш да я премахнеш от списъка.'));
                return;
            }
            open(target.start, target.end, true, surface, focusAnchor);
        }
        root.addEventListener('click', event => {
            const word = event.target.closest('.cr-word');
            if (!word || !root.contains(word) || window.getSelection().toString().trim()) { return; }
            const i = Number(word.dataset.crUnit);
            const expression = phraseMap.get(i);
            open(expression ? expression.start : i, expression ? expression.end : i);
        });
        root.addEventListener('keydown', event => {
            const word = event.target.closest('.cr-word');
            if (!word) { return; }
            const i = Number(word.dataset.crUnit);
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault(); const expression = phraseMap.get(i);
                open(expression ? expression.start : i, expression ? expression.end : i, true);
            } else if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
                event.preventDefault();
                let next = event.key === 'Home' ? 0 : event.key === 'End' ? words.length - 1
                    : Math.max(0, Math.min(words.length - 1, i + (event.key === 'ArrowRight' ? 1 : -1)));
                if (words[next]) { word.tabIndex = -1; words[next].tabIndex = 0; words[next].focus(); }
            }
        });
        return true;
    };
    const init = (cmid, strings) => {
        cmid = Number(cmid);
        if (initialisations.has(cmid)) { return initialisations.get(cmid); }
        // The activity and the legacy output hook may both request startup before AJAX resolves.
        const pending = mount(cmid, strings).catch(() => {
            startupError(cmid, strings);
            return false;
        }).then(mounted => {
            if (!mounted) { initialisations.delete(cmid); }
            return mounted;
        });
        initialisations.set(cmid, pending);
        return pending;
    };
    return {init, collect, build: BUILD};
});
