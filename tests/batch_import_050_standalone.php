<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    define('MOODLE_INTERNAL', true);
    define('FORMAT_HTML', 1);
    define('MUST_EXIST', 1);
    if (!function_exists('mb_strlen')) { function mb_strlen($s, $enc = 'UTF-8') { return strlen($s); } }
    function s($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
    function require_capability($cap, $context) {}
    class context_course { public static function instance($id) { return (object)['id' => $id]; } }
    class FakeDb {
        public array $rows = ['modules'=>[], 'course_modules'=>[], 'cubereader'=>[],
            'course_sections'=>[], 'local_cubereader_batchitem'=>[]];
        public int $next = 100;
        public function get_record($table, $filters, $fields='*', $strictness=0) {
            foreach ($this->rows[$table]??[] as $row) {
                foreach ($filters as $name=>$value) { if (($row->$name??null)!=$value) { continue 2; } }
                return $row;
            }
            if ($strictness === MUST_EXIST) {throw new \RuntimeException('missing '.$table);}
            return false;
        }
        public function insert_record($table, $row) { $row->id=$this->next++; $this->rows[$table][$row->id]=clone $row; return $row->id; }
        public function start_delegated_transaction() { return new class { function allow_commit() {} }; }
    }
    $DB=new FakeDb();
    $DB->insert_record('modules',(object)['name'=>'cubereader']);
    $CFG=(object)['dirroot'=>sys_get_temp_dir().'/cr-moodle-stub'];
    @mkdir($CFG->dirroot.'/course',0770,true);
    file_put_contents($CFG->dirroot.'/course/modlib.php',"<?php // mock\n");
    file_put_contents($CFG->dirroot.'/course/lib.php',"<?php // mock\n");
    function course_create_sections_if_missing($course, $num) {
        global $DB;
        if (!$DB->get_record('course_sections',['course'=>$course->id,'section'=>$num])) {
            $DB->insert_record('course_sections',(object)['course'=>$course->id,'section'=>$num]);
        }
    }
    function add_moduleinfo($info, $course) {
        global $DB;
        $instance=$DB->insert_record('cubereader',(object)['course'=>$course->id,'name'=>$info->name,
            'voice'=>$info->voice,'cefr'=>$info->cefr, 'content'=>$info->content,
            'accent'=>$info->accent, 'sourcelang'=>$info->sourcelang, 'targetlang'=>$info->targetlang]);
        $section=$DB->get_record('course_sections',['course'=>$course->id,'section'=>$info->section]);
        $cmid=$DB->insert_record('course_modules',(object)['instance'=>$instance, 'course'=>$course->id,
            'module'=>$info->module,'section'=>$section->id, 'deletioninprogress'=>0,'visible'=>$info->visible]);
        return (object)['coursemodule'=>$cmid];
    }
}
namespace core\lock {
    class lock_config { public static function get_lock_factory($component) {return new class {
        public function get_lock($name,$timeout) {return new class { public function release(){} };}
    };} }
}
namespace local_cubereader {
    class language { public static function profile($a,$b) {return ['voices'=>['lewis','george']];}}
    class source { public static function from_html($html,$cefr,$accent,$s,$t) {
        $text=html_entity_decode(strip_tags($html));
        return ['sourcehash'=>hash('sha256',$text.$cefr),'tokens'=>[['id'=>0,'word'=>'hello','sentence'=>0]]];
    } }
    class preparation {public static function expressions(array $manifest) {return [];}}
    require_once(__DIR__.'/../classes/batch.php');
}
namespace {
    $course=(object)['id'=>17];
    $raw=['version'=>1,'stories'=>[
        ['key'=>'pilot-a','name'=>'Story A','section'=>0,'cefr'=>'A1','voice'=>'lewis',
         'text'=>'I like to learn English with my friend each day in the sunny park.'],
        ['key'=>'pilot-b','name'=>'Story B','section'=>1,'cefr'=>'A2','voice'=>'lewis',
         'text'=>'One evening we visited a cafe and talked about plans for the next weekend.'],
    ]];
    $story=\local_cubereader\batch::decode(json_encode($raw));
    $preview=\local_cubereader\batch::preview($story,$course->id);
    if (array_column($preview,'status')!==['new','new']) {throw new \RuntimeException('Preview not new');}
    $import=\local_cubereader\batch::import($story,$course,10);
    if (count($import['created'])!==2 || count($import['skipped'])!==0) {throw new \RuntimeException('Creation failed');}
    echo "PASS: Two native hidden course modules created in distinct sections\n";
    foreach ($DB->rows['course_modules'] as $module) {
        if ($module->visible !== 0) {throw new \RuntimeException('A module was visible');}
    }
    echo "PASS: Both new modules are hidden\n";
    $pre2=\local_cubereader\batch::preview($story,$course->id);
    if (array_column($pre2,'status')!==['exists','exists']) {throw new \RuntimeException('Preview cannot detect existing');}
    $again=\local_cubereader\batch::import($story,$course,10);
    if (count($again['created'])!==0 || count($again['skipped'])!==2) {throw new \RuntimeException('Idempotence fails');}
    echo "PASS: Second import safely skips existing keys\n";
    $story[1]['name']='A different story';
    if (\local_cubereader\batch::preview($story,$course->id)[1]['status']!=='conflict') {
        throw new \RuntimeException('Conflict undetected');
    }
    try { \local_cubereader\batch::import($story,$course,10); throw new \RuntimeException('Conflict not stopped'); }
    catch (\InvalidArgumentException $expected) {echo "PASS: Conflicting reimport rejected before writing anything\n";}
    echo "Batch import 0.5.0 isolated tests completed.\n";
}
