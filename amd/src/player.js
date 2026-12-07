/* SPDX-License-Identifier: GPL-3.0-or-later */
define(['local_cubereader/strings'], function(Strings) {
    'use strict';
    const time = seconds => {
        const value = Number.isFinite(seconds) && seconds > 0 ? Math.floor(seconds) : 0;
        return Math.floor(value / 60) + ':' + String(value % 60).padStart(2, '0');
    };
    const node = (tag, cls, text) => {
        const element = document.createElement(tag); element.className = cls;
        if (text !== undefined) { element.textContent = text; }
        return element;
    };
    const icons = {
        play: 'M8 5v14l11-7z', pause: 'M7 5h3v14H7zM14 5h3v14h-3z',
        back: 'M8 5v14M19 5 9 12l10 7z', forward: 'M16 5v14M5 5l10 7L5 19z',
        volume: 'M4 9v6h4l5 4V5L8 9zM17 8c3 2 3 6 0 8M19 5c5 4 5 10 0 14',
        muted: 'M4 9v6h4l5 4V5L8 9zM17 9l5 6M22 9l-5 6'
    };
    const icon = key => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', icons[key]);
        svg.append(path); return svg;
    };
    const init = async strings => {
        if (!strings) {
            const keys = ['play', 'pause', 'back', 'forward', 'seek', 'speed', 'mute', 'unmute', 'title', 'error'];
            try {
                const translated = await Strings.get(keys.map(key => 'player' + key));
                strings = Object.fromEntries(keys.map(key => [key, translated['player' + key]]));
            } catch (error) { return; } // Keep the native audio controls when enhancement cannot start.
        }
        document.querySelectorAll('#region-main audio').forEach(audio => {
            if (audio.dataset.crPlayerMounted || audio.closest('.video-js') || audio.classList.contains('vjs-tech')) { return; }
            if (!audio.dataset.crPlayer && !audio.closest('.cube-reader-story, .cr-activity')) { return; }
            audio.dataset.crPlayerMounted = '1';
            // UI labels and timestamps must never become part of the canonical story text.
            const player = node('section', 'cr-audio-player cube-reader-ignore'); player.setAttribute('aria-label', strings.title);
            const heading = node('div', 'cr-player-heading', strings.title);
            const row = node('div', 'cr-player-controls');
            const button = (cls, key, label) => {
                const element = node('button', cls); element.type = 'button'; element.append(icon(key));
                element.setAttribute('aria-label', label); element.title = label; return element;
            };
            const play = button('cr-player-play', 'play', strings.play);
            const back = button('cr-player-skip', 'back', strings.back);
            const forward = button('cr-player-skip', 'forward', strings.forward);
            const middle = node('div', 'cr-player-middle');
            const timeline = node('input', 'cr-player-seek'); timeline.type = 'range';
            timeline.min = '0'; timeline.max = '1000'; timeline.value = '0'; timeline.step = '1'; timeline.disabled = true;
            timeline.setAttribute('aria-label', strings.seek);
            const timestamps = node('div', 'cr-player-times');
            const elapsed = node('span', 'cr-player-elapsed', '0:00');
            const duration = node('span', 'cr-player-duration', '0:00'); timestamps.append(elapsed, duration);
            middle.append(timeline, timestamps);
            const speed = node('select', 'cr-player-speed'); speed.setAttribute('aria-label', strings.speed); speed.title = strings.speed;
            [0.75, 1, 1.25, 1.5].forEach(value => {
                const option = node('option', '', value + '×'); option.value = String(value); speed.append(option);
            }); speed.value = '1';
            const mute = button('cr-player-mute', 'volume', strings.mute); mute.setAttribute('aria-pressed', 'false');
            row.append(play, back, forward, middle, speed, mute);
            const error = node('p', 'cr-player-error'); error.hidden = true; error.setAttribute('role', 'status');
            player.append(heading, row, error); audio.after(player);
            const syncPlay = () => {
                const paused = audio.paused || audio.ended;
                play.replaceChildren(icon(paused ? 'play' : 'pause'));
                play.setAttribute('aria-label', paused ? strings.play : strings.pause);
                play.title = paused ? strings.play : strings.pause;
                player.classList.toggle('cr-playing', !paused);
            };
            const syncTime = () => {
                const ready = Number.isFinite(audio.duration) && audio.duration > 0;
                timeline.disabled = !ready;
                const percent = ready ? Math.min(100, 100 * audio.currentTime / audio.duration) : 0;
                timeline.value = String(Math.round(percent * 10)); timeline.style.setProperty('--cr-progress', percent + '%');
                elapsed.textContent = time(audio.currentTime); duration.textContent = time(audio.duration);
                timeline.setAttribute('aria-valuetext', time(audio.currentTime) + ' / ' + time(audio.duration));
            };
            play.addEventListener('click', async() => {
                error.hidden = true;
                if (!audio.paused && !audio.ended) { audio.pause(); return; }
                document.querySelectorAll('audio').forEach(other => { if (other !== audio) { other.pause(); } });
                // This also stops detached pronunciation players in the Reader.
                document.dispatchEvent(new Event('cubereader:storyplay'));
                try { await audio.play(); }
                catch (failure) { error.textContent = strings.error; error.hidden = false; syncPlay(); }
            });
            back.addEventListener('click', () => { if (!timeline.disabled) { audio.currentTime = Math.max(0, audio.currentTime - 10); syncTime(); } });
            forward.addEventListener('click', () => { if (!timeline.disabled) { audio.currentTime = Math.min(audio.duration, audio.currentTime + 10); syncTime(); } });
            timeline.addEventListener('input', () => { if (!timeline.disabled) { audio.currentTime = Number(timeline.value) * audio.duration / 1000; syncTime(); } });
            speed.addEventListener('change', () => { audio.playbackRate = Number(speed.value); });
            mute.addEventListener('click', () => { audio.muted = !audio.muted; });
            audio.addEventListener('volumechange', () => {
                mute.replaceChildren(icon(audio.muted ? 'muted' : 'volume'));
                mute.setAttribute('aria-label', audio.muted ? strings.unmute : strings.mute);
                mute.title = audio.muted ? strings.unmute : strings.mute; mute.setAttribute('aria-pressed', String(audio.muted));
            });
            ['play', 'pause', 'ended'].forEach(event => audio.addEventListener(event, syncPlay));
            ['loadedmetadata', 'durationchange', 'timeupdate', 'emptied'].forEach(event => audio.addEventListener(event, syncTime));
            audio.addEventListener('error', () => { error.textContent = strings.error; error.hidden = false; syncPlay(); });
            // Keep native audio available if JavaScript fails before enhancement is complete.
            audio.controls = false; audio.hidden = true; syncTime(); syncPlay();
        });
    };
    return {init};
});
