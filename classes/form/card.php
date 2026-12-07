<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\form;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');
final class card extends \moodleform {
    public function definition(): void {
        $m = $this->_form;
        $m->addElement('hidden', 'id'); $m->setType('id', PARAM_INT);
        $m->addElement('hidden', 'sourcehash'); $m->setType('sourcehash', PARAM_ALPHANUM);
        $m->addElement('static', 'surface', get_string('word', 'local_cubereader'), s($this->_customdata['surface']));
        $m->addElement('static', 'sentence', get_string('context', 'local_cubereader'), s($this->_customdata['sentence']));
        foreach (['lemma', 'ipa', 'translation_bg', 'example_en', 'example_bg', 'note_bg', 'tts_text'] as $key) {
            $m->addElement('text', $key, get_string($key, 'local_cubereader'), ['size' => 70]);
            $m->setType($key, PARAM_RAW_TRIMMED);
            if ($key !== 'note_bg') {
                $m->addRule($key, null, 'required', null, 'client');
            }
        }
        $m->addElement('static', 'ttsnote', '', get_string('tts_text_help', 'local_cubereader'));
        $m->addElement('submit', 'nextreview', get_string('reviewnext', 'local_cubereader'));
        $this->add_action_buttons(true, get_string('savecard', 'local_cubereader'));
    }
}
