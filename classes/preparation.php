<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();

/** Resume from stored contextual cards; generation remains one request at a time. */
final class preparation {
    /** Curated lexical units are prepared exactly once per source version. */
    public static function expressions(array $manifest): array {
        if (empty($manifest['tokens']) || !isset($manifest['tokens'][0]['word'], $manifest['tokens'][0]['sentence'])) { return []; }
        $phrases = ['of course', 'a little', 'a bit', 'get across', 'by doing', 'be able to', 'have to',
            'talk to', 'in front of', 'as well as', 'in spite of', 'look forward to', 'take care of',
            'because of', 'instead of', 'according to', 'at least', 'at the moment', 'in fact',
            'for example', 'such as', 'even though', 'as soon as', 'right now', 'a lot of',
            'used to', 'going to', 'would like to', 'make sure', 'find out', 'give up',
            'look after', 'look for', 'wake up', 'come back', 'go on', 'in order to', 'on the other hand'];
        usort($phrases, static fn($a, $b) => count(explode(' ', $b)) <=> count(explode(' ', $a)));
        $tokens = $manifest['tokens'];
        $occupied = []; $result = [];
        foreach ($phrases as $expression) {
            $parts = explode(' ', $expression); $size = count($parts);
            for ($i = 0; $i <= count($tokens) - $size; $i++) {
                $match = $tokens[$i]['sentence'] === $tokens[$i + $size - 1]['sentence'];
                for ($j = 0; $match && $j < $size; $j++) {
                    $match = !isset($occupied[$i + $j]) && strtolower(str_replace('’', "'", $tokens[$i + $j]['word'])) === $parts[$j];
                }
                if (!$match) { continue; }
                for ($j = 0; $j < $size; $j++) { $occupied[$i + $j] = true; }
                $result[] = ['start' => $i, 'end' => $i + $size - 1, 'surface' => $expression];
            }
        }
        return $result;
    }
    public static function state(array $manifest, array $entries, string $profilehash): array {
        $ready = [];
        $readyphrases = [];
        foreach ($entries as $entry) {
            if ($entry->sourcehash !== $manifest['sourcehash']
                    || (empty($entry->reviewed) && !hash_equals($profilehash, $entry->providerhash))) { continue; }
            if ((int)$entry->unitstart === (int)$entry->unitend) {
                $ready[(int)$entry->unitstart] = true;
            } else {
                $readyphrases[$entry->unitstart . ':' . $entry->unitend] = true;
            }
        }
        $missing = [];
        foreach ($manifest['tokens'] as $token) {
            if (!isset($ready[$token['id']])) { $missing[] = $token['id']; }
        }
        $phrases = self::expressions($manifest);
        $missingphrases = array_values(array_filter($phrases,
            static fn($item) => !isset($readyphrases[$item['start'] . ':' . $item['end']])));
        $total = count($manifest['tokens']) + count($phrases);
        return ['manifest' => $manifest, 'missing' => $missing, 'missingphrases' => $missingphrases,
            'total' => $total, 'prepared' => $total - count($missing) - count($missingphrases)];
    }
    public static function run(int $cmid, string $action, string $sourcehash, bool $automated): array {
        global $DB;
        // Both local and activity-specific management capabilities are enforced here.
        [$cm] = util::setup_page($cmid, true);
        $manifest = source::load($cmid, true);
        if ($sourcehash !== '' && !hash_equals($manifest['sourcehash'], $sourcehash)) {
            throw new \moodle_exception('sourcechanged', 'local_cubereader');
        }
        $profilehash = provider::fingerprint(provider::profile());
        $entries = $DB->get_records('local_cubereader_entry', ['cmid' => $cmid,
            'sourcehash' => $manifest['sourcehash']], 'unitstart, unitend');
        $state = self::state($manifest, $entries, $profilehash);
        if ($action === 'plan') { return $state; }
        if ($action !== 'finish' || $sourcehash === '') { throw new \moodle_exception('invalidselection', 'local_cubereader'); }
        $lock = \core\lock\lock_config::get_lock_factory('local_cubereader')->get_lock('generation', 0);
        if (!$lock) { throw new \moodle_exception('pending', 'local_cubereader'); }
        try {
            $manifest = source::load($cmid, true);
            if (!hash_equals($manifest['sourcehash'], $sourcehash)) { throw new \moodle_exception('sourcechanged', 'local_cubereader'); }
            $entries = $DB->get_records('local_cubereader_entry', ['cmid' => $cmid, 'sourcehash' => $sourcehash], 'unitstart, unitend');
            $state = self::state($manifest, $entries, $profilehash);
            if ($state['missing'] || $state['missingphrases']) { throw new \moodle_exception('preparationincomplete', 'local_cubereader'); }
            if ($automated) {
                $config = util::source_config($cm);
                $config->approvedonly = 0;
                $config->allowlive = 0;
                $config->timemodified = time();
                // Update only these settings; never overwrite a concurrently edited story or media.
                $DB->update_record($cm->modname === 'cubereader' ? 'cubereader' : 'local_cubereader_page',
                    (object)['id' => $config->id, 'approvedonly' => 0, 'allowlive' => 0, 'timemodified' => $config->timemodified]);
            }
            $state['downloadurl'] = (new \moodle_url('/local/cubereader/export.php', ['id' => $cmid,
                'download' => 'zip', 'complete' => 1, 'sourcehash' => $sourcehash]))->out(false);
            return $state;
        } finally { $lock->release(); }
    }
}
