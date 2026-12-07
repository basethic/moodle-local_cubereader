/* SPDX-License-Identifier: GPL-3.0-or-later */
define(['core/str'], function(Str) {
    'use strict';
    const get = async(keys, supplied) => {
        // Keep compatibility with v0.1 callers that pass their own strings.
        if (supplied) { return supplied; }
        // Moodle emits its language data after AMD startup code in the footer.
        if (document.readyState === 'loading') {
            await new Promise(resolve => document.addEventListener('DOMContentLoaded', resolve, {once: true}));
        }
        const values = await Str.getStrings(keys.map(key => ({key, component: 'local_cubereader'})));
        return Object.fromEntries(keys.map((key, index) => [key, values[index]]));
    };
    return {get};
});
