<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// Actual preparation service; isolated DB, source and capability/lock boundaries.
namespace core\lock {
    final class lock_config {
        public static bool $busy = false;
        public static function get_lock_factory($component) { return new self(); }
        public function get_lock($key, $timeout) { return self::$busy ? false : new self(); }
        public function release() {}
    }
}
namespace local_cubereader {
    final class util {
        public static bool $manage = true;
        public static string $modname = 'cubereader';
        public static function setup_page($cmid, $manage = false): array {
            if (!$manage || !self::$manage) { throw new \moodle_exception('nopermissions'); }
            return [(object)['id' => $cmid, 'modname' => self::$modname]];
        }
        public static function source_config($cm) { return (object)['id' => 12]; }
    }
    final class source {
        public static array $manifest;
        public static int $calls = 0;
        public static bool $changeonsecond = false;
        public static function load($cmid, $manage = false) {
            self::$calls++;
            $out = self::$manifest;
            if (self::$changeonsecond && self::$calls >= 2) { $out['sourcehash'] = 'new-text'; }
            return $out;
        }
    }
    final class provider {
        public static function profile() { return []; }
        public static function fingerprint($profile) { return 'current-profile'; }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true);
    class moodle_exception extends \RuntimeException { public function __construct($code, $component = '') { parent::__construct($code); } }
    class moodle_url {
        private string $url;
        public function __construct($path, $params) { $this->url = $path . '?' . http_build_query($params); }
        public function out($escaped = true) { return $this->url; }
    }
    require(__DIR__ . '/../classes/preparation.php');
    use local_cubereader\preparation;
    use local_cubereader\source;
    use local_cubereader\util;
    $checks = 0;
    function check($value, $message) { global $checks; if (!$value) { throw new \RuntimeException($message); } $checks++; }
    function rejects($callback, $code) { try { $callback(); } catch (moodle_exception $e) { check($e->getMessage() === $code, $code); return; } throw new \RuntimeException('Expected ' . $code); }
    source::$manifest = ['cmid' => 17, 'sourcehash' => 'text', 'tokens' => [['id'=>0],['id'=>1],['id'=>2],['id'=>3]]];
    $DB = new class {
        public array $entries = [], $updates = [];
        public function get_records($table, $params, $sort = '') { return $this->entries; }
        public function update_record($table, $record) { $this->updates[] = [$table, clone $record]; }
    };
    function entry($position, $reviewed, $profile = 'current-profile') {
        return (object)['sourcehash'=>'text','unitstart'=>$position,'unitend'=>$position,'reviewed'=>$reviewed,'providerhash'=>$profile];
    }
    $DB->entries = [entry(0,1,'old-profile'),entry(1,0),entry(2,0,'old-profile')];
    $phrase = entry(0,0); $phrase->unitend=1; $DB->entries[]=$phrase;
    $stale = entry(3,1); $stale->sourcehash='old-text'; $DB->entries[]=$stale;
    $plan = preparation::run(17,'plan','',true);
    check($plan['missing'] === [2,3] && $plan['prepared'] === 2 && $plan['total'] === 4, 'Resume skips current contextual cards and reviewed corrections, not stale profiles, phrases or old text.');
    check(!$DB->updates, 'Planning never changes publication settings.');
    rejects(fn()=>preparation::run(17,'finish','text',true),'preparationincomplete');
    check(!$DB->updates, 'Incomplete preparation never changes publication settings.');
    $DB->entries[] = entry(2,0); $DB->entries[] = entry(3,0);
    $done = preparation::run(17,'finish','text',false);
    check(str_contains($done['downloadurl'],'complete=1') && str_contains($done['downloadurl'],'sourcehash=text'), 'Full package URL binds to the prepared source version.');
    check(!$DB->updates, 'Opting out preserves strict publication policy.');
    $done = preparation::run(17,'finish','text',true);
    [$table,$update] = $DB->updates[0];
    check($table==='cubereader' && $update->id===12 && $update->approvedonly===0 && $update->allowlive===0, 'Automatic activity mode shows prepared content without learner generation.');
    check(array_keys((array)$update) === ['id','approvedonly','allowlive','timemodified'], 'Finish cannot overwrite story text or media.');
    check($DB->entries[1]->reviewed===0, 'Automation never claims human card review.');
    util::$modname='page'; preparation::run(17,'finish','text',true);
    check($DB->updates[1][0]==='local_cubereader_page', 'Legacy Page settings use the correct table.');
    rejects(fn()=>preparation::run(17,'finish','wrong',true),'sourcechanged');
    rejects(fn()=>preparation::run(17,'unknown','text',true),'invalidselection');
    util::$manage=false;
    rejects(fn()=>preparation::run(17,'plan','',true),'nopermissions'); util::$manage=true;
    \core\lock\lock_config::$busy=true;
    rejects(fn()=>preparation::run(17,'finish','text',true),'pending'); \core\lock\lock_config::$busy=false;
    source::$calls=0; source::$changeonsecond=true;
    rejects(fn()=>preparation::run(17,'finish','text',true),'sourcechanged');
    check(count($DB->updates)===2, 'Failed finish attempts cannot change settings.');
    echo json_encode(['status'=>'PASS','assertions'=>$checks,'boundaries'=>'isolated Moodle DB, source, capability and lock doubles'],JSON_PRETTY_PRINT) . PHP_EOL;
}
